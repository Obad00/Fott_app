<?php

namespace Tests\Feature\Http;

use App\Models\AuditLog;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class ClientLoginTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    private function withPassword(Client $client, string $password = 'linge-propre'): Client
    {
        $client->password = $password;
        $client->save();

        return $client;
    }

    public function test_a_paid_client_signs_in_with_phone_and_password(): void
    {
        $client = $this->withPassword($this->activeClient(attrs: ['phone' => '221770001122']));

        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])->assertRedirect('/client');

        $this->assertTrue(Auth::guard('client')->user()->is($client));
        $this->assertSame(1, AuditLog::where('action', 'Connexion client')->count());
    }

    public function test_wrong_password_unknown_number_and_no_password_get_the_same_answer(): void
    {
        $this->withPassword($this->activeClient(attrs: ['phone' => '221770001122']));
        $this->activeClient(attrs: ['phone' => '221770003344']); // inscrit avant les mots de passe

        foreach ([['77 000 11 22', 'mauvais-mot'], ['77 999 99 99', 'linge-propre'], ['77 000 33 44', 'linge-propre']] as [$phone, $password]) {
            $this->post('/connexion', ['phone' => $phone, 'password' => $password])
                ->assertSessionHasErrors(['phone' => 'Téléphone ou mot de passe incorrect.']);
        }
        $this->assertFalse(Auth::guard('client')->check());
    }

    public function test_a_client_who_has_not_paid_sees_the_payment_page_instead(): void
    {
        $this->withPassword($this->unpaidClient(attrs: ['phone' => '221770001122']));

        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])->assertRedirect('/paiement');

        $this->assertFalse(Auth::guard('client')->check());
        $this->get('/paiement')->assertOk()->assertSee('Payer avec Wave')->assertSee('Payez <span class="amount">16'."\u{00A0}".'000 FCFA</span>', false);
    }

    public function test_once_the_office_records_the_payment_the_client_can_sign_in(): void
    {
        $client = $this->withPassword($this->unpaidClient(attrs: ['phone' => '221770001122']));
        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])->assertRedirect('/paiement');

        $sub = $client->subscriptions()->sole();
        $staff = $this->coordinator();
        $this->actingAs($staff, 'staff')->post("/coord/client/{$client->id}/paiement", ['subscription_id' => $sub->id, 'amount' => 16000, 'method' => 'wave']);
        Auth::guard('staff')->logout();

        $this->get('/paiement')->assertRedirect('/connexion');
        $this->get('/connexion')->assertSee('Votre paiement est bien reçu. Connectez-vous.');
        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])->assertRedirect('/client');
    }

    public function test_payment_page_without_a_pending_client_goes_to_login(): void
    {
        $this->get('/paiement')->assertRedirect('/connexion');
    }

    public function test_five_failures_per_number_block_for_fifteen_minutes(): void
    {
        $this->withPassword($this->activeClient(attrs: ['phone' => '221770001122']));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'mauvais-mot']);
        }
        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])
            ->assertSessionHasErrors(['phone' => 'Trop d’essais. Réessayez dans 15 minutes.']);

        $this->travel(16)->minutes();
        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'linge-propre'])->assertRedirect('/client');
    }

    public function test_the_old_recover_address_leads_to_login(): void
    {
        $this->get('/retrouver')->assertRedirect('/connexion')->assertStatus(301);
        $this->post('/retrouver/code', ['phone' => '77 000 11 22', 'code' => '123456'])->assertNotFound();
        $this->get('/connexion')->assertOk()->assertSee('Mot de passe oublié ? Appelez le 78 156 01 56.');
    }

    public function test_the_office_gives_a_new_password(): void
    {
        $client = $this->activeClient(attrs: ['phone' => '221770001122']);
        $this->actingAs($this->coordinator(), 'staff');

        $this->get("/coord/client/{$client->id}")->assertSee('Pas encore de mot de passe');
        $this->post("/coord/client/{$client->id}/mot-de-passe", ['client_password' => 'court'])
            ->assertSessionHasErrors(['client_password' => 'Le mot de passe doit faire au moins 8 caractères.']);
        $this->post("/coord/client/{$client->id}/mot-de-passe", ['client_password' => 'nouveau-mot'])
            ->assertSessionHas('status', 'Mot de passe changé. Donnez-le au client par téléphone.');

        $this->assertTrue(Hash::check('nouveau-mot', $client->fresh()->password));
        $log = AuditLog::where('action', 'Mot de passe client changé')->sole();
        $this->assertStringNotContainsString('nouveau-mot', json_encode($log->toArray()));
        $this->get("/coord/client/{$client->id}")->assertSee('Le client a un mot de passe.');
    }
}
