<?php

namespace Tests\Feature\Office;

use App\Actions\ExpireSubscriptions;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\PickupSlots;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    private function comfort(): Plan
    {
        return Plan::where('name', 'FOTT Comfort')->firstOrFail();
    }

    public function test_first_payment_activates_the_subscription(): void
    {
        $client = $this->unpaidClient();
        $sub = $client->subscriptions()->sole();
        $staff = $this->asStaff();

        $this->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 16000, 'method' => 'wave', 'reference' => 'WV-123'])
            ->assertRedirect('/coord');

        $sub->refresh();
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertSame(['2026-11-25', '2026-12-24'], [$sub->starts_on->toDateString(), $sub->ends_on->toDateString()]);
        $payment = Payment::sole();
        $this->assertSame([PaymentStatus::Received, 'WV-123', $staff->id], [$payment->status, $payment->transaction_ref, $payment->verified_by]);
        $this->get('/coord')->assertSee('Paiement enregistré.')->assertSee('Payés aujourd’hui')->assertSee('Vérifié par Moussa');
    }

    public function test_orange_money_is_no_longer_accepted_by_the_office(): void
    {
        $client = $this->unpaidClient();
        $sub = $client->subscriptions()->sole();
        $this->asStaff();

        $this->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 16000, 'method' => 'orange_money'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, Payment::count());
        $this->get("/coord/client/{$client->id}")->assertDontSee('Orange Money');
    }

    public function test_wrong_amount_and_second_payment_are_refused(): void
    {
        $client = $this->unpaidClient();
        $sub = $client->subscriptions()->sole();
        $this->asStaff();

        $this->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 15000, 'method' => 'wave'])
            ->assertSessionHasErrors(['amount' => 'Le montant doit être de 16'."\u{00A0}".'000'."\u{00A0}".'FCFA.']);
        $this->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 16000, 'method' => 'wave']);
        $this->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 16000, 'method' => 'wave'])
            ->assertSessionHasErrors(['amount' => 'Cet abonnement n’est pas en attente de paiement.']);

        $this->assertSame(1, Payment::count());
    }

    public function test_an_active_subscriber_renews_from_the_day_after_paid_until(): void
    {
        $client = $this->activeClient('2026-11-18'); // payé jusqu'au 17 déc.
        $this->asStaff();

        // Changement de formule et de durée : Comfort à l'année.
        $this->post("/coord/client/{$client->id}/paiement", ['offer' => $this->comfort()->id.'|annuel', 'amount' => 460800, 'method' => 'wave'])
            ->assertRedirect('/coord')->assertSessionHasNoErrors();

        $new = Subscription::latest('id')->first();
        $this->assertSame(SubscriptionStatus::Active, $new->status);
        $this->assertSame(['2026-12-18', '2027-12-17'], [$new->starts_on->toDateString(), $new->ends_on->toDateString()]);
        $this->assertSame([460800, 60, 4], [$new->price, $new->quota_kg, $new->cycles_included]);
        $this->assertTrue(AuditLog::where('action', 'Abonnement renouvelé')->exists());

        // Le client garde son abonnement en cours, et voit le nouveau « payé jusqu'au ».
        $client = $client->fresh();
        $this->assertSame('2026-11-18', $client->subscriptionOn()->starts_on->toDateString());
        $this->assertSame('2027-12-17', $client->paidUntil()->toDateString());
        $this->actingAs($client, 'client')->get('/client')->assertSee('Payé jusqu’au ven. 17 déc.');
    }

    public function test_an_expired_subscriber_renews_from_the_payment_day(): void
    {
        $client = $this->activeClient('2026-10-20'); // payé jusqu'au 19 nov.
        app(ExpireSubscriptions::class)->handle();
        $this->asStaff();

        $this->post("/coord/client/{$client->id}/paiement", ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'especes']);

        $new = Subscription::latest('id')->first();
        $this->assertSame(['2026-11-25', '2026-12-24'], [$new->starts_on->toDateString(), $new->ends_on->toDateString()]);
    }

    public function test_renewal_rules(): void
    {
        $client = $this->activeClient('2026-11-18');
        $this->asStaff();
        $url = "/coord/client/{$client->id}/paiement";

        $this->post($url, ['offer' => $this->essential()->id.'|mensuel', 'amount' => 48000, 'method' => 'wave'])
            ->assertSessionHasErrors(['amount' => 'Le montant doit être de 16'."\u{00A0}".'000'."\u{00A0}".'FCFA pour FOTT Essential (par mois).']);
        $this->post($url, ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave'])->assertSessionHasNoErrors();
        $this->post($url, ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave'])
            ->assertSessionHasErrors(['amount' => 'Cet abonnement est déjà renouvelé jusqu’au dimanche 17 janvier.']);

        $unpaid = $this->unpaidClient();
        $this->post("/coord/client/{$unpaid->id}/paiement", ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave'])
            ->assertSessionHasErrors(['amount' => 'Ce client a un abonnement à payer : encaissez-le d’abord.']);
    }

    public function test_renewals_card_window(): void
    {
        $this->activeClient('2026-10-28', attrs: ['name' => 'Termine Bientot']);   // jusqu'au 27 nov.
        $this->activeClient('2026-10-22', attrs: ['name' => 'Termine Recemment']); // jusqu'au 21 nov.
        $this->activeClient('2026-10-10', attrs: ['name' => 'Termine Depuis Longtemps']); // jusqu'au 9 nov.
        $this->activeClient('2026-11-20', attrs: ['name' => 'Pas Concerne']);      // jusqu'au 19 déc.
        $renewed = $this->activeClient('2026-10-28', attrs: ['name' => 'Deja Renouvele']);
        app(ExpireSubscriptions::class)->handle();
        $this->asStaff();
        $this->post("/coord/client/{$renewed->id}/paiement", ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave']);

        $html = $this->get('/coord')->getContent();
        $card = substr($html, strpos($html, 'id="renouvellements"'));
        $card = substr($card, 0, strpos($card, '</section>'));

        $this->assertStringContainsString('Termine Bientot', $card);
        $this->assertStringContainsString('Se termine le ven. 27 nov.', $card);
        $this->assertStringContainsString('Termine Recemment', $card);
        $this->assertStringContainsString('Terminé le sam. 21 nov.', $card);
        $this->assertStringNotContainsString('Termine Depuis Longtemps', $card);
        $this->assertStringNotContainsString('Pas Concerne', $card);
        $this->assertStringNotContainsString('Deja Renouvele', $card); // il apparaît seulement dans « Payés aujourd’hui »
        $this->assertStringContainsString('Deja Renouvele', $html);
    }

    public function test_a_renewed_client_can_book_in_the_new_period(): void
    {
        $client = $this->activeClient('2026-10-28'); // jusqu'au 27 nov. : aucun week-end proposé
        $this->assertSame([], app(PickupSlots::class)->offered($client));

        $this->asStaff();
        $this->post("/coord/client/{$client->id}/paiement", ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave']);

        $days = collect(app(PickupSlots::class)->offered(Client::find($client->id)))->map(fn ($d) => $d['date']->toDateString())->all();
        $this->assertSame(['2026-11-28', '2026-11-29', '2026-12-05', '2026-12-06'], $days);
    }
}
