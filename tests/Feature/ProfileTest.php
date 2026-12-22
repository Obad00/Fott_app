<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    private function clientWithPassword(): Client
    {
        $client = $this->activeClient(attrs: ['phone' => '221770001122', 'name' => 'Aminata Sarr']);
        $client->password = 'ancien-mot';
        $client->save();

        return $client->fresh();
    }

    public function test_client_profile_page_shows_infos_and_password_forms(): void
    {
        $this->actingAs($this->clientWithPassword(), 'client');

        $this->get('/client')->assertSee('href="/client/profil"', false)->assertDontSee('action="/client/infos"', false);
        $this->get('/client/profil')->assertOk()
            ->assertSee('Téléphone : 77 000 11 22')
            ->assertSee('value="Aminata Sarr"', false)
            ->assertSee('action="/client/profil/mot-de-passe"', false)
            ->assertSee('name="current_password"', false);
        $this->get('/client/profil')->assertDontSee('/coord');
    }

    public function test_client_changes_password_and_stays_signed_in(): void
    {
        $client = $this->clientWithPassword();
        $this->actingAs($client, 'client');

        $this->post('/client/profil/mot-de-passe', ['current_password' => 'mauvais', 'new_password' => 'nouveau-mot', 'new_password_confirmation' => 'nouveau-mot'])
            ->assertSessionHasErrors(['current_password' => 'Le mot de passe actuel n’est pas bon.']);
        $this->post('/client/profil/mot-de-passe', ['current_password' => 'ancien-mot', 'new_password' => 'court', 'new_password_confirmation' => 'court'])
            ->assertSessionHasErrors(['new_password' => 'Le nouveau mot de passe doit faire au moins 8 caractères.']);
        $this->post('/client/profil/mot-de-passe', ['current_password' => 'ancien-mot', 'new_password' => 'nouveau-mot', 'new_password_confirmation' => 'autre-mot'])
            ->assertSessionHasErrors(['new_password' => 'Les deux mots de passe sont différents.']);

        $this->post('/client/profil/mot-de-passe', ['current_password' => 'ancien-mot', 'new_password' => 'nouveau-mot', 'new_password_confirmation' => 'nouveau-mot'])
            ->assertRedirect('/client/profil')->assertSessionHas('status', 'Mot de passe changé.');

        $this->assertTrue(Hash::check('nouveau-mot', $client->fresh()->password));
        $this->assertTrue(Auth::guard('client')->check());
        $log = AuditLog::where('action', 'Mot de passe changé (profil)')->sole();
        $this->assertStringNotContainsString('nouveau-mot', json_encode($log->toArray()));

        Auth::guard('client')->logout();
        $this->post('/connexion', ['phone' => '77 000 11 22', 'password' => 'nouveau-mot'])->assertRedirect('/client');
    }

    public function test_a_client_without_password_can_set_one_without_the_current(): void
    {
        $client = $this->activeClient();
        $this->actingAs($client, 'client');

        $this->get('/client/profil')->assertDontSee('name="current_password"', false);
        $this->post('/client/profil/mot-de-passe', ['new_password' => 'nouveau-mot', 'new_password_confirmation' => 'nouveau-mot'])
            ->assertRedirect('/client/profil');
        $this->assertTrue(Hash::check('nouveau-mot', $client->fresh()->password));
    }

    public function test_guests_cannot_open_the_profiles(): void
    {
        $this->get('/client/profil')->assertRedirect('/connexion');
        $this->get('/coord/profil')->assertRedirect('/bureau');
    }

    public function test_staff_profile_changes_name_and_password(): void
    {
        $staff = $this->asStaff();

        $this->get('/coord')->assertSee('href="/coord/profil"', false);
        $this->get('/coord/profil')->assertOk()->assertSee('value="Moussa Ba"', false)->assertSee('Rôle : Coordinateur');

        $this->post('/coord/profil', ['name' => 'Moussa Bâ'])->assertRedirect('/coord/profil');
        $this->assertSame('Moussa Bâ', $staff->fresh()->name);
        $this->assertSame(1, AuditLog::where('action', 'Profil bureau modifié')->count());

        $this->post('/coord/profil/mot-de-passe', ['current_password' => 'mauvais', 'new_password' => 'nouveau-mot-de-passe', 'new_password_confirmation' => 'nouveau-mot-de-passe'])
            ->assertSessionHasErrors('current_password');
        $this->post('/coord/profil/mot-de-passe', ['current_password' => 'password-test-123', 'new_password' => 'court-123', 'new_password_confirmation' => 'court-123'])
            ->assertSessionHasErrors(['new_password' => 'Le nouveau mot de passe doit faire au moins 10 caractères.']);
        $this->post('/coord/profil/mot-de-passe', ['current_password' => 'password-test-123', 'new_password' => 'nouveau-mot-de-passe', 'new_password_confirmation' => 'nouveau-mot-de-passe'])
            ->assertRedirect('/coord/profil');

        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $staff->fresh()->password));
        // La session en cours reste valable (auth.session) :
        $this->get('/coord')->assertOk();
    }

    public function test_staff_cannot_change_role_or_phone_from_the_profile(): void
    {
        $staff = $this->asStaff();

        $this->post('/coord/profil', ['name' => 'Moussa Ba', 'role' => 'admin', 'phone' => '77 999 99 99']);

        $staff->refresh();
        $this->assertFalse($staff->isAdmin());
        $this->assertNotSame('221779999999', $staff->phone);
    }
}
