<?php

namespace Tests\Feature\Office;

use App\Actions\RequestLoginCode;
use App\Actions\RequestPickup;
use App\Enums\Slot;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\LoginCode;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class ClientsTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_lists_and_search(): void
    {
        $this->activeClient('2026-11-25', attrs: ['name' => 'Abonne Actif', 'phone' => '221770009911']);
        $this->unpaidClient(attrs: ['name' => 'Pas Paye']);
        $this->asStaff();

        $this->get('/coord/clients')->assertOk()->assertSee('Abonne Actif')->assertDontSee('Pas Paye')->assertSee('Abonné');
        $this->get('/coord/clients?vue=impaye')->assertSee('Pas Paye')->assertDontSee('Abonne Actif')->assertSee('À payer');
        $this->get('/coord/clients?vue=tous')->assertSee('Pas Paye')->assertSee('Abonne Actif')->assertDontSee('J’ai payé');
        $this->get('/coord/clients?vue=tous&q=9911')->assertSee('Abonne Actif')->assertDontSee('Pas Paye');
        $this->get('/coord/clients?vue=tous&q=Mermoz')->assertSee('Abonne Actif');
    }

    public function test_fiche_shows_subscription_payments_cycles_journal_and_pending_code(): void
    {
        $client = $this->activeClient('2026-11-25', attrs: ['name' => 'Aminata Sarr', 'phone' => '221770001122']);
        app(RequestPickup::class)->handle($client, CarbonImmutable::parse('2026-11-28'), Slot::Morning);
        app(RequestLoginCode::class)->handle('77 000 11 22', '10.0.0.1');
        $code = LoginCode::sole()->code_encrypted;
        $this->asStaff();

        $this->get("/coord/client/{$client->id}")->assertOk()
            ->assertSee('Aminata Sarr')->assertSee('FOTT Essential')->assertSee('Collecte demandée')
            ->assertSee('Code de connexion')->assertSee(substr($code, 0, 3).' '.substr($code, 3))
            ->assertSee('Mettre en pause')->assertSee('Résilier');
    }

    public function test_pause_blocks_new_pickups_without_moving_the_end_date(): void
    {
        $client = $this->activeClient('2026-11-25');
        $sub = $client->subscriptions()->sole();
        $staff = $this->asStaff();

        $this->post("/coord/abonnement/{$sub->id}/statut", ['status' => 'pause'])->assertSessionHasErrors('reason');
        $this->post("/coord/abonnement/{$sub->id}/statut", ['status' => 'pause', 'reason' => 'Voyage'])->assertSessionHasNoErrors();

        $sub->refresh();
        $this->assertSame([SubscriptionStatus::Paused, '2026-12-24'], [$sub->status, $sub->ends_on->toDateString()]);
        try {
            app(RequestPickup::class)->handle($client->fresh(), CarbonImmutable::parse('2026-11-28'), Slot::Morning);
            $this->fail('Collecte refusée attendue.');
        } catch (ValidationException $e) {
            $this->assertSame('Votre abonnement n’est pas actif.', $e->errors()['when'][0]);
        }
        $this->actingAs($client, 'client')->get('/client')->assertSee('Abonnement en pause')->assertDontSee('Demander une collecte');

        // Le bureau corrige la date de fin (motif), puis reprend (même compte bureau).
        $this->asStaff($staff);
        $this->post("/coord/abonnement/{$sub->id}/fin", ['ends_on' => '2027-01-07', 'reason' => '2 semaines de pause'])->assertSessionHasNoErrors();
        $this->post("/coord/abonnement/{$sub->id}/statut", ['status' => 'reprise', 'reason' => 'Retour'])->assertSessionHasNoErrors();
        $sub->refresh();
        $this->assertSame([SubscriptionStatus::Active, '2027-01-07'], [$sub->status, $sub->ends_on->toDateString()]);
        $this->assertSame(['avant' => '2026-12-24', 'après' => '2027-01-07'], AuditLog::where('action', 'Date de fin corrigée')->sole()->data);
    }

    public function test_end_date_cannot_overlap_the_next_subscription(): void
    {
        $client = $this->activeClient('2026-11-18');
        $this->asStaff();
        $this->post("/coord/client/{$client->id}/paiement", ['offer' => $this->essential()->id.'|mensuel', 'amount' => 16000, 'method' => 'wave']);
        $first = Subscription::orderBy('id')->first();

        $this->post("/coord/abonnement/{$first->id}/fin", ['ends_on' => '2026-12-20', 'reason' => 'Test'])
            ->assertSessionHasErrors(['ends_on' => 'La fin doit être avant le début de l’abonnement suivant (ven. 18 déc.).']);
        $this->post("/coord/abonnement/{$first->id}/fin", ['ends_on' => '2026-11-10', 'reason' => 'Test'])->assertSessionHasErrors('ends_on');
    }

    public function test_cancel_and_close_without_follow_up(): void
    {
        $active = $this->activeClient('2026-11-25');
        $unpaid = $this->unpaidClient(attrs: ['name' => 'Sans Suite']);
        $this->asStaff();
        $this->get('/coord')->assertSee('Sans Suite')->assertSee('<title>(1) Aujourd’hui · FOTT</title>', false);

        $this->post('/coord/abonnement/'.$unpaid->subscriptions()->sole()->id.'/statut', ['status' => 'sans_suite', 'reason' => 'Ne répond plus'])->assertSessionHasNoErrors();
        $this->post('/coord/abonnement/'.$active->subscriptions()->sole()->id.'/statut', ['status' => 'resilier', 'reason' => 'Déménagement'])->assertSessionHasNoErrors();

        $this->assertSame(SubscriptionStatus::Cancelled, $unpaid->subscriptions()->sole()->status);
        $this->assertSame(SubscriptionStatus::Cancelled, $active->subscriptions()->sole()->status);
        $this->assertTrue(AuditLog::where('action', 'Classé sans suite')->where('reason', 'Ne répond plus')->exists());
        $this->get('/coord')->assertDontSee('Sans Suite')->assertSee('<title>Aujourd’hui · FOTT</title>', false);
        // Action impossible depuis ce statut
        $this->post('/coord/abonnement/'.$active->subscriptions()->sole()->id.'/statut', ['status' => 'pause', 'reason' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_payment_from_the_fiche(): void
    {
        $client = $this->unpaidClient();
        $this->asStaff();

        $this->get("/coord/client/{$client->id}")->assertSee('Enregistrer un paiement')->assertSee('name="subscription_id"', false);
        $this->from("/coord/client/{$client->id}")->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $client->subscriptions()->sole()->id, 'amount' => 16000, 'method' => 'especes'])->assertSessionHasNoErrors();
        $this->assertSame(SubscriptionStatus::Active, $client->subscriptions()->sole()->status);
        $this->get("/coord/client/{$client->id}")->assertSee('name="offer"', false);
    }
}
