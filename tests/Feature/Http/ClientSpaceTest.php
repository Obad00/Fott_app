<?php

namespace Tests\Feature\Http;

use App\Actions\RecordPayment;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\PaymentMethod;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\LoginCode;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class ClientSpaceTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->freezeWednesday();
    }

    public function test_guests_are_sent_to_recover_and_clients_away_from_public_pages(): void
    {
        $this->get('/client')->assertRedirect('/connexion');
        $this->get('/client/etat')->assertRedirect('/connexion');

        $this->actingAs($this->unpaidClient(), 'client');
        $this->get('/')->assertRedirect('/client');
        $this->get('/connexion')->assertRedirect('/client');
    }

    public function test_unpaid_client_sees_the_wave_payment_link(): void
    {
        $client = $this->unpaidClient(attrs: ['name' => 'Aminata Sarr']);

        $this->actingAs($client, 'client')->get('/client')->assertOk()
            ->assertSee('Bonjour Aminata')
            ->assertSee('FOTT Essential · 20 kg · 2 passages par mois')
            ->assertSee('Payez <span class="amount">16'."\u{00A0}".'000 FCFA</span>', false)
            ->assertSee('href="https://pay.wave.com/m/M_sn_Ui_PWEw3C_I5/c/sn/"', false)
            ->assertDontSee('J’ai payé')
            ->assertDontSee('Lien de paiement')
            ->assertDontSee('Demander une collecte')
            ->assertSee('data-live="/client/etat"', false);
    }

    public function test_recorded_payment_activates_and_shows_the_counters_once_welcomed(): void
    {
        $client = $this->unpaidClient();
        app(RecordPayment::class)->handle(Staff::factory()->create(), $client->subscriptions()->first(), 16000, PaymentMethod::Wave, 'TX-1');

        $this->actingAs($client, 'client')->get('/client')
            ->assertSee('Paiement reçu : votre abonnement est actif !')
            ->assertSee('Demander une collecte')
            ->assertSee('Payé jusqu’au jeu. 24 déc.')
            ->assertSee('0 kg sur 20')
            ->assertSee('0 sur 2');
        $this->get('/client')->assertDontSee('Paiement reçu');
    }

    public function test_booking_shows_the_tracking_and_hides_the_request_button(): void
    {
        $client = $this->activeClient('2026-11-25');
        $this->actingAs($client, 'client');

        $this->get('/client/collecte')->assertOk()
            ->assertSee('samedi 28 novembre')->assertSee('value="2026-11-28|matin"', false)
            ->assertSee('dimanche 6 décembre');

        $this->post('/client/collecte', ['when' => '2026-11-28|apres_midi'])->assertRedirect('/client');

        $this->get('/client')
            ->assertSee('C’est noté ! Nous passons samedi 28 novembre, 14 h – 18 h.')
            ->assertSee('Nous venons chercher votre linge')
            ->assertSee('sam. 28 nov. · 14 h – 18 h')
            ->assertSee('1 sur 2')
            ->assertSee('Annuler cette collecte')
            ->assertSee('Votre passage vous sera rendu.')
            ->assertDontSee('Demander une collecte');
    }

    public function test_cancel_through_the_screen_and_not_someone_else_pickup(): void
    {
        $client = $this->activeClient('2026-11-25');
        $this->actingAs($client, 'client')->post('/client/collecte', ['when' => '2026-11-28|matin']);
        $cycle = Cycle::sole();

        $this->post('/client/annuler/'.$cycle->id)->assertRedirect('/client');
        $this->assertSame(CycleStep::Cancelled, $cycle->fresh()->step);
        $this->get('/client')->assertSee('Collecte annulée. Votre passage vous est rendu.')->assertSee('0 sur 2');

        $other = $this->activeClient('2026-11-25');
        $this->actingAs($other, 'client')->post('/client/collecte', ['when' => '2026-11-29|matin']);
        $this->actingAs($client, 'client')->post('/client/annuler/'.Cycle::where('client_id', $other->id)->value('id'))->assertForbidden();
    }

    public function test_steps_advanced_by_the_office_show_on_the_tracking(): void
    {
        $client = $this->activeClient('2026-11-25');
        $cycle = Cycle::create(['client_id' => $client->id, 'subscription_id' => $client->subscriptions()->first()->id, 'pickup_date' => '2026-11-28', 'slot' => 'matin']);
        $cycle->update(['step' => CycleStep::PickedUp, 'picked_up_at' => now(), 'weight_kg' => 12]);

        $this->actingAs($client, 'client')->get('/client')
            ->assertSee('Votre linge est avec nous')
            ->assertSee('aujourd’hui à 10 h 00 · 12 kg')
            ->assertSee('12 kg sur 20')
            ->assertSee('Demander une collecte');

        $cycle->update(['step' => CycleStep::DroppedOff, 'dropped_off_at' => now()]);
        $this->get('/client')->assertSee('FOTT vous appelle pour confirmer');
    }

    public function test_live_route_returns_only_a_fingerprint_that_changes_with_the_state(): void
    {
        $client = $this->activeClient('2026-11-25', attrs: ['name' => 'Aminata Sarr', 'phone' => '221770001122']);
        LoginCode::issue('221770001122');
        $this->actingAs($client, 'client');

        $first = $this->getJson('/client/etat')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['v'], array_keys($first->json()));
        $body = $first->getContent();
        foreach (['Aminata', '221770001122', '77 000 11 22', LoginCode::sole()->code_encrypted] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }

        $this->post('/client/collecte', ['when' => '2026-11-28|matin']);
        $this->assertNotSame($first->json('v'), $this->getJson('/client/etat')->json('v'));
    }

    public function test_report_a_problem_and_update_infos(): void
    {
        $client = $this->activeClient('2026-11-25');
        $this->actingAs($client, 'client');

        $this->post('/client/probleme', ['category' => 'retard'])->assertRedirect('/client');
        $this->assertSame(IncidentCategory::Late, Incident::sole()->category);
        $this->post('/client/probleme', ['category' => 'client_absent'])->assertSessionHasErrors('category');

        $this->post('/client/infos', ['name' => 'Nouveau Nom', 'quartier' => 'Yoff', 'address' => 'Rue 5'])->assertRedirect('/client/profil');
        $client->refresh();
        $this->assertSame(['Nouveau Nom', 'Yoff', 'Rue 5'], [$client->name, $client->quartier->name, $client->address]);
        $this->post('/client/infos', ['name' => 'X', 'quartier' => 'Dakar-Plateau', 'address' => 'Rue 5'])
            ->assertSessionHasErrors(['quartier' => 'Nous ne passons pas encore dans ce quartier. Appelez le 78 156 01 56.']);
    }

    public function test_logout_forgets_this_phone(): void
    {
        $this->actingAs($this->unpaidClient(), 'client')->post('/deconnexion')->assertRedirect('/');

        $this->get('/client')->assertRedirect('/connexion');
    }

    public function test_conditions_page_exists(): void
    {
        $this->get('/conditions')->assertOk()->assertSee('Les conditions de FOTT sont en cours de rédaction.');
    }
}
