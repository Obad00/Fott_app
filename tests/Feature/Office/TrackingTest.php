<?php

namespace Tests\Feature\Office;

use App\Actions\RequestPickup;
use App\Enums\CallResult;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Slot;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Laundry;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    private Courier $courier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
        $this->courier = Courier::factory()->create(['name' => 'Ousmane Sow']);
    }

    /** Collecte prévue samedi, livreur attribué. Essential : 20 kg, 1 000 F le kilo en plus. */
    private function planned(?Client $client = null, string $day = '2026-11-28'): Cycle
    {
        $cycle = app(RequestPickup::class)->handle($client ?? $this->activeClient('2026-11-25'), CarbonImmutable::parse($day), Slot::Morning);
        $cycle->update(['courier_id' => $this->courier->id]);

        return $cycle->fresh();
    }

    private function weigh(Cycle $cycle, int $kg, ?string $accord = null)
    {
        return $this->post("/coord/cycle/{$cycle->id}/pesee", array_filter(['weight' => $kg, 'accord' => $accord]));
    }

    private function overagePayment(Cycle $cycle): ?Payment
    {
        return Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->latest('id')->first();
    }

    public function test_weighing_within_the_plan_picks_up_the_laundry(): void
    {
        $cycle = $this->planned();
        $this->asStaff();

        $this->weigh($cycle, 18)->assertSessionHasNoErrors();

        $cycle->refresh();
        $this->assertSame(CycleStep::PickedUp, $cycle->step);
        $this->assertSame([18, 18, 0, 1000], [$cycle->weighed_kg, $cycle->weight_kg, $cycle->overage_kg, $cycle->overage_price_per_kg]);
        $this->assertNotNull($cycle->picked_up_at);
        $this->assertNull($this->overagePayment($cycle));
        $this->weigh($cycle, 18)->assertSessionHasErrors('weight');
    }

    public function test_weighing_needs_a_courier(): void
    {
        $cycle = $this->planned();
        $cycle->update(['courier_id' => null]);
        $this->asStaff();

        $this->weigh($cycle, 10)->assertSessionHasErrors(['weight' => 'Attribuez d’abord un livreur.']);
    }

    public function test_overage_needs_the_client_answer_then_creates_a_payment_to_collect(): void
    {
        $cycle = $this->planned();
        $this->asStaff();

        $this->weigh($cycle, 23)->assertSessionHasErrors(['accord' => 'Dépassement de 3 kg (3'."\u{00A0}".'000'."\u{00A0}".'FCFA) : indiquez la réponse du client.']);
        $this->assertSame(CycleStep::Planned, $cycle->fresh()->step);

        $this->weigh($cycle, 23, 'oui')->assertSessionHasNoErrors();
        $payment = $this->overagePayment($cycle);
        $this->assertSame([3000, PaymentStatus::Due], [$payment->amount, $payment->status]);
        $this->assertTrue($cycle->fresh()->overage_accepted);

        // Client : « Payez 3 000 FCFA » ; bureau : carte « Dépassements à encaisser ».
        $this->actingAs($cycle->client, 'client')->get('/client')->assertSee('Dépassement de forfait · 3 kg')->assertSee('pour finaliser le paiement.');
        $this->get('/coord')->assertSee('Dépassements à encaisser')->assertSee('<title>(1) Aujourd’hui · FOTT</title>', false);

        $this->post("/coord/paiement/{$payment->id}/recu", ['amount' => 3000, 'method' => 'wave'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::Received, $payment->fresh()->status);
        $this->post("/coord/paiement/{$payment->id}/recu", ['amount' => 3000, 'method' => 'wave'])->assertSessionHasErrors('amount');
        $this->get('/coord')->assertDontSee('Dépassements à encaisser');
    }

    public function test_refused_overage_opens_a_problem_and_blocks_the_laundry(): void
    {
        $cycle = $this->planned();
        $this->asStaff();

        $this->weigh($cycle, 23, 'non')->assertSessionHasNoErrors();

        $this->assertNull($this->overagePayment($cycle));
        $incident = Incident::sole();
        $this->assertSame([IncidentCategory::Refused, IncidentStatus::Open], [$incident->category, $incident->status]);
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'recupere'])
            ->assertSessionHasErrors(['step' => $cycle->reference.' : dépassement refusé, résolvez le problème avant le lavage.']);
        $this->get('/coord')->assertSee('Problèmes signalés')->assertSee('Que décide-t-on ?');
    }

    public function test_refusal_resolution_client_accepts(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 23, 'non');

        $this->post('/coord/incident/'.Incident::sole()->id.'/resoudre', ['choice' => 'accepte', 'resolution' => 'Rappel du client'])->assertSessionHasNoErrors();

        $this->assertSame([3000, PaymentStatus::Due], [$this->overagePayment($cycle)->amount, $this->overagePayment($cycle)->status]);
        $this->assertSame(IncidentStatus::Resolved, Incident::sole()->status);
        $this->assertSame(1, AuditLog::where('action', 'Problème résolu')->count(), 'une seule ligne de résolution');
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'recupere'])->assertSessionHasNoErrors();
        $this->assertSame(CycleStep::AtLaundry, $cycle->fresh()->step);
    }

    public function test_refusal_resolution_plan_only_keeps_the_remaining_kilos(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 23, 'non');

        $this->post('/coord/incident/'.Incident::sole()->id.'/resoudre', ['choice' => 'forfait', 'resolution' => '3 kg rendus au client']);

        $cycle->refresh();
        $this->assertSame([23, 20, 0], [$cycle->weighed_kg, $cycle->weight_kg, $cycle->overage_kg]);
        $this->assertNull($this->overagePayment($cycle));
        $this->assertSame(20, $cycle->subscription->usageIn($cycle->subscription->periodAt())['kg']);
    }

    public function test_refusal_resolution_goodwill_needs_a_reason(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 23, 'non');
        $id = Incident::sole()->id;

        $this->post("/coord/incident/{$id}/resoudre", ['choice' => 'geste', 'resolution' => ''])->assertSessionHasErrors('resolution');
        $this->post("/coord/incident/{$id}/resoudre", ['resolution' => 'Offert'])->assertSessionHasErrors('choice');
        $this->post("/coord/incident/{$id}/resoudre", ['choice' => 'geste', 'resolution' => 'Client fidèle'])->assertSessionHasNoErrors();

        $this->assertSame(0, $cycle->fresh()->overage_kg);
        $this->assertTrue(AuditLog::where('action', 'Geste commercial')->where('reason', 'Client fidèle')->exists());
    }

    public function test_next_steps_until_dropped_off_with_the_only_laundry(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 10);

        foreach (['recupere' => CycleStep::AtLaundry, 'blanchisserie' => CycleStep::OutForDelivery, 'en_route' => CycleStep::DroppedOff] as $from => $expected) {
            $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => $from])->assertSessionHasNoErrors();
            $this->assertSame($expected, $cycle->fresh()->step);
        }
        $cycle->refresh();
        $this->assertSame(Laundry::where('name', 'Blanchisserie Teranga')->value('id'), $cycle->laundry_id);
        $this->assertNotNull($cycle->dropped_off_at);

        // Une page restée ouverte (étape vue : en route) ne fait plus rien.
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'en_route'])
            ->assertSessionHasErrors(['step' => $cycle->reference.' a déjà changé d’étape (maintenant : livré, à confirmer).']);
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'remis'])->assertSessionHasErrors('step');
    }

    public function test_with_two_laundries_the_office_must_choose(): void
    {
        $other = Laundry::factory()->create(['name' => 'Blanchisserie Yoff']);
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 10);

        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'recupere'])->assertSessionHasErrors(['step' => $cycle->reference.' : choisissez la blanchisserie.']);
        $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => 'recupere', 'laundry_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $cycle->fresh()->laundry_id);
    }

    public function test_group_next_step_skips_and_lists_what_cannot_move(): void
    {
        $a = $this->planned($this->activeClient('2026-11-25'), '2026-11-28');
        $b = $this->planned($this->activeClient('2026-11-25'), '2026-11-29');
        $c = $this->planned($this->activeClient('2026-11-25'), '2026-11-29');
        $this->asStaff();
        $this->weigh($a, 10);
        $this->weigh($b, 23, 'non'); // refus ouvert : bloqué

        $this->from('/coord/suivi')->post('/coord/suivi/etape', ['items' => [$a->id => 'recupere', $b->id => 'recupere', $c->id => 'planifie']])
            ->assertSessionHas('status', '1 linge passé à l’étape suivante. Ignorés : '.$b->reference.' : dépassement refusé, résolvez le problème avant le lavage. '.$c->reference.' : pesez d’abord le linge.');

        $this->assertSame([CycleStep::AtLaundry, CycleStep::PickedUp, CycleStep::Planned], [$a->fresh()->step, $b->fresh()->step, $c->fresh()->step]);
    }

    private function droppedOff(): Cycle
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 10);
        foreach (['recupere', 'blanchisserie', 'en_route'] as $from) {
            $this->post("/coord/cycle/{$cycle->id}/etape", ['from' => $from]);
        }

        return $cycle->fresh();
    }

    public function test_call_confirmed_delivers(): void
    {
        $cycle = $this->droppedOff();
        $this->get('/coord')->assertSee('Livraisons à confirmer par appel');

        $this->post("/coord/cycle/{$cycle->id}/appel", ['outcome' => 'confirme'])->assertSessionHasNoErrors();

        $cycle->refresh();
        $this->assertSame([CycleStep::Delivered, CallResult::Confirmed], [$cycle->step, $cycle->call_result]);
        $this->actingAs($cycle->client, 'client')->get('/client')->assertSee('Votre linge est livré');
    }

    public function test_no_answer_stays_to_confirm(): void
    {
        $cycle = $this->droppedOff();

        $this->post("/coord/cycle/{$cycle->id}/appel", ['outcome' => 'pas_de_reponse']);

        $this->assertSame(CycleStep::DroppedOff, $cycle->fresh()->step);
        $this->get('/coord')->assertSee('Livraisons à confirmer par appel')->assertSee('rappeler');
    }

    public function test_disputed_delivery_leaves_the_card_and_is_delivered_on_resolution(): void
    {
        $cycle = $this->droppedOff();

        $this->post("/coord/cycle/{$cycle->id}/appel", ['outcome' => 'conteste', 'note' => 'Il manque une chemise']);

        $this->assertSame(CycleStep::DroppedOff, $cycle->fresh()->step);
        $page = $this->get('/coord');
        $page->assertDontSee('Livraisons à confirmer par appel')->assertSee('Livraison contestée')
            ->assertSee('<title>(1) Aujourd’hui · FOTT</title>', false); // compté une seule fois
        $this->post("/coord/cycle/{$cycle->id}/appel", ['outcome' => 'confirme'])->assertSessionHasErrors('outcome');

        $this->post('/coord/incident/'.Incident::sole()->id.'/resoudre', ['resolution' => 'Chemise retrouvée et rapportée'])->assertSessionHasNoErrors();
        $this->assertSame(CycleStep::Delivered, $cycle->fresh()->step);
    }

    public function test_weight_correction_needs_a_reason_and_cancels_an_unpaid_overage(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 23, 'oui');

        $this->post("/coord/cycle/{$cycle->id}/poids", ['weight' => 19])->assertSessionHasErrors('reason');
        $this->post("/coord/cycle/{$cycle->id}/poids", ['weight' => 19, 'reason' => 'Erreur de saisie'])->assertSessionHasNoErrors();

        $this->assertSame(PaymentStatus::Cancelled, $this->overagePayment($cycle)->status);
        $this->assertSame(1, Payment::count(), 'jamais supprimé');
        $log = AuditLog::where('action', 'Poids corrigé')->sole();
        $this->assertSame(['avant' => ['poids' => 23, 'dépassement_kg' => 3], 'après' => ['poids' => 19, 'dépassement_kg' => 0]], $log->data);
        $this->get("/coord/cycle/{$cycle->id}")->assertSee('Poids corrigé')->assertSee('Erreur de saisie')->assertSee('Moussa Ba');
    }

    public function test_correction_after_payment_received_shows_the_gap_and_refunds_nothing(): void
    {
        $cycle = $this->planned();
        $this->asStaff();
        $this->weigh($cycle, 23, 'oui');
        $payment = $this->overagePayment($cycle);
        $this->post("/coord/paiement/{$payment->id}/recu", ['amount' => 3000, 'method' => 'especes']);

        $this->post("/coord/cycle/{$cycle->id}/poids", ['weight' => 21, 'reason' => 'Repesé']);

        $this->assertSame([3000, PaymentStatus::Received], [$payment->fresh()->amount, $payment->fresh()->status]);
        $this->assertTrue(AuditLog::where('action', 'Écart sur dépassement')->exists());
        $this->get("/coord/cycle/{$cycle->id}")->assertSee('Écart : 2'."\u{00A0}".'000 FCFA reçus en trop. Rien n’est remboursé ni facturé automatiquement.');
    }

    public function test_cancel_before_pickup_gives_the_passage_back(): void
    {
        $cycle = $this->planned();
        $this->asStaff();

        $this->post("/coord/cycle/{$cycle->id}/statut", ['status' => 'annule'])->assertSessionHasErrors('reason');
        $this->post("/coord/cycle/{$cycle->id}/statut", ['status' => 'annule', 'reason' => 'Client absent'])->assertSessionHasNoErrors();

        $sub = $cycle->subscription;
        $this->assertSame(['cycles' => 0, 'kg' => 0], $sub->usageIn($sub->periodAt()));
    }

    public function test_cancel_after_pickup_keeps_the_passage_unless_given_back(): void
    {
        $kept = $this->planned($this->activeClient('2026-11-25'), '2026-11-28');
        $given = $this->planned($this->activeClient('2026-11-25'), '2026-11-29');
        $this->asStaff();
        $this->weigh($kept, 23, 'oui');
        $this->weigh($given, 12);

        $this->post("/coord/cycle/{$kept->id}/statut", ['status' => 'annule', 'reason' => 'Linge rendu non lavé']);
        $this->post("/coord/cycle/{$given->id}/statut", ['status' => 'annule', 'reason' => 'Erreur', 'return_passage' => 1]);

        $usage = fn (Cycle $c) => $c->subscription->usageIn($c->subscription->periodAt());
        $this->assertSame(['cycles' => 1, 'kg' => 0], $usage($kept->fresh()), 'passage compté, kilos non');
        $this->assertSame(['cycles' => 0, 'kg' => 0], $usage($given->fresh()));
        $this->assertSame(PaymentStatus::Cancelled, $this->overagePayment($kept)->status);
    }

    public function test_tracking_page_lists_and_filters(): void
    {
        $a = $this->planned($this->activeClient('2026-11-25', attrs: ['name' => 'Prevue Client']), '2026-11-28');
        $b = $this->planned($this->activeClient('2026-11-25', attrs: ['name' => 'Lavage Client']), '2026-11-29');
        $this->asStaff();
        $this->weigh($b, 10);

        // Le champ du poids est vide (la variable des onglets ne doit pas y fuir).
        $this->get('/coord/suivi?etape=planifie')->assertSee('<input name="weight" inputmode="numeric" value=""', false)->assertDontSee('value="annule" required', false);
        $this->get('/coord/suivi')->assertOk()->assertSee('Prevue Client')->assertSee('Lavage Client')->assertSee('Peser')->assertSee('Étape suivante pour la sélection');
        $this->get('/coord/suivi?etape=planifie')->assertSee('Prevue Client')->assertDontSee('Lavage Client');
        $this->get('/coord/suivi?etape=nimporte')->assertSessionHasErrors('etape');
        $this->get('/coord')->assertSee('<nav class="snav" aria-label="Menu"><a href="/coord" class="on">Aujourd’hui</a><a href="/coord/suivi" class="">Suivi</a></nav>', false);
    }
}
