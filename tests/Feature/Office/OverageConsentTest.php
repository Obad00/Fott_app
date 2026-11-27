<?php

namespace Tests\Feature\Office;

use App\Actions\RequestPickup;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Slot;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

/** L'accord du client porte sur un montant (Essential : 20 kg, 1 000 F le kilo en plus). */
class OverageConsentTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    private Cycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
        $this->cycle = app(RequestPickup::class)->handle($this->activeClient('2026-11-25'), CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        $this->cycle->update(['courier_id' => Courier::factory()->create()->id]);
        $this->asStaff();
        $this->post("/coord/cycle/{$this->cycle->id}/pesee", ['weight' => 23, 'accord' => 'oui']); // 3 kg acceptés
    }

    /** @return list<array{0: int, 1: PaymentStatus}> */
    private function payments(): array
    {
        return Payment::where('cycle_id', $this->cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->get()
            ->map(fn ($p) => [$p->amount, $p->status])->all();
    }

    private function correct(int $kg, ?string $accord = null)
    {
        return $this->post("/coord/cycle/{$this->cycle->id}/poids", array_filter(['weight' => $kg, 'reason' => 'Repesé', 'accord' => $accord]));
    }

    private function receiveFirst(): void
    {
        $p = Payment::where('cycle_id', $this->cycle->id)->sole();
        $this->post("/coord/paiement/{$p->id}/recu", ['amount' => $p->amount, 'method' => 'wave']);
    }

    public function test_an_increase_beyond_the_consent_asks_the_client_again_for_the_difference(): void
    {
        $this->correct(25)->assertSessionHasErrors(['accord' => 'Le dépassement passe à 5 kg, soit 2 kg de plus que l’accord du client (3 kg). Indiquez sa réponse pour la différence (2'."\u{00A0}".'000'."\u{00A0}".'FCFA).']);
        $this->assertSame(23, $this->cycle->fresh()->weighed_kg, 'rien n’a changé');
    }

    public function test_accepted_increase_after_payment_creates_a_complement_for_the_difference_only(): void
    {
        $this->receiveFirst();

        $this->correct(25, 'oui')->assertSessionHasNoErrors();

        $this->assertSame([[3000, PaymentStatus::Received], [2000, PaymentStatus::Due]], $this->payments());
        $this->assertSame(5, $this->cycle->fresh()->overage_accepted_kg);
        $this->get("/coord/cycle/{$this->cycle->id}")->assertDontSee('Écart');
    }

    public function test_accepted_increase_before_payment_adjusts_the_pending_payment(): void
    {
        $this->correct(25, 'oui')->assertSessionHasNoErrors();

        $this->assertSame([[5000, PaymentStatus::Due]], $this->payments());
    }

    public function test_refused_increase_opens_a_problem_and_keeps_the_accepted_amount(): void
    {
        $this->receiveFirst();

        $this->correct(25, 'non')->assertSessionHasNoErrors();

        $cycle = $this->cycle->fresh();
        $this->assertSame([5, 3, false], [$cycle->overage_kg, $cycle->overage_accepted_kg, $cycle->overage_accepted]);
        $this->assertSame([[3000, PaymentStatus::Received]], $this->payments(), 'pas de paiement pour la part refusée');
        $incident = Incident::sole();
        $this->assertSame([IncidentCategory::Refused, IncidentStatus::Open], [$incident->category, $incident->status]);
        $this->assertStringContainsString('Hausse du dépassement refusée : 2 kg de plus', $incident->description);
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'recupere'])->assertSessionHasErrors('step');
    }

    public function test_plan_only_after_a_refused_increase_keeps_the_accepted_kilos(): void
    {
        $this->correct(25, 'non');

        $this->post('/coord/incident/'.Incident::sole()->id.'/resoudre', ['choice' => 'forfait', 'resolution' => '2 kg rendus']);

        $cycle = $this->cycle->fresh();
        $this->assertSame([25, 23, 3], [$cycle->weighed_kg, $cycle->weight_kg, $cycle->overage_kg]);
        $this->assertSame([[3000, PaymentStatus::Due]], $this->payments());
    }

    public function test_goodwill_after_a_refused_increase_offers_only_the_difference(): void
    {
        $this->correct(25, 'non');

        $this->post('/coord/incident/'.Incident::sole()->id.'/resoudre', ['choice' => 'geste', 'resolution' => 'Client fidèle']);

        $this->assertSame([3, 25], [$this->cycle->fresh()->overage_kg, $this->cycle->fresh()->weight_kg]);
        $this->assertSame([[3000, PaymentStatus::Due]], $this->payments());
    }

    public function test_a_decrease_or_the_same_overage_keeps_the_consent(): void
    {
        $this->correct(23)->assertSessionHasNoErrors(); // égal : pas de question
        $this->assertSame([[3000, PaymentStatus::Due]], $this->payments());

        $this->correct(22)->assertSessionHasNoErrors(); // baisse : accord conservé, montant ajusté
        $this->assertSame([[2000, PaymentStatus::Due]], $this->payments());
        $this->assertSame(3, $this->cycle->fresh()->overage_accepted_kg);

        $this->correct(23)->assertSessionHasNoErrors(); // remonte, mais reste dans l'accord (3 kg) : pas de question
        $this->assertSame([[3000, PaymentStatus::Due]], $this->payments());
    }

    public function test_a_refusal_closed_by_a_correction_back_within_the_consent_says_so(): void
    {
        $this->correct(25, 'non'); // accord 3 kg, hausse à 5 kg refusée
        $incident = Incident::sole();
        $this->assertSame(IncidentStatus::Open, $incident->status);

        $this->correct(23)->assertSessionHasNoErrors(); // retour à 3 kg : dans la limite de l'accord

        $incident->refresh();
        $this->assertSame(IncidentStatus::Resolved, $incident->status);
        $this->assertSame('Dépassement ramené dans la limite de l’accord du client (3 kg).', $incident->resolution);
        $this->assertSame([[3000, PaymentStatus::Due]], $this->payments());
    }

    public function test_the_accept_wording_is_used_only_when_the_client_just_said_yes(): void
    {
        $this->correct(25, 'non');

        $this->correct(25, 'oui')->assertSessionHasNoErrors();

        $this->assertSame('Le client accepte le dépassement.', Incident::sole()->resolution);
    }
}
