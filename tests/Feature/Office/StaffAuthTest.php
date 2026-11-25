<?php

namespace Tests\Feature\Office;

use App\Models\AuditLog;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\FottFixtures;
use Tests\Concerns\OfficeFixtures;
use Tests\TestCase;

class StaffAuthTest extends TestCase
{
    use FottFixtures, OfficeFixtures, RefreshDatabase;

    private const PASSWORD = 'mot-de-passe-bureau';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
        $this->coordinator(['phone' => '221770000002', 'password' => self::PASSWORD]);
    }

    public function test_staff_logs_in_with_phone_and_password(): void
    {
        $this->get('/bureau')->assertOk()->assertSee('Bureau FOTT')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => self::PASSWORD])->assertRedirect('/coord');

        $staff = Staff::sole();
        $this->assertTrue(Auth::guard('staff')->user()->is($staff));
        $this->assertFalse(Auth::guard('client')->check());
        $this->assertNotNull($staff->last_login_at);
        $this->assertTrue(AuditLog::where('action', 'Connexion bureau')->exists());
        $this->get('/coord')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/bureau')->assertRedirect('/coord');
    }

    public function test_wrong_password_and_unknown_number_get_the_same_message(): void
    {
        $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => 'mauvais'])
            ->assertSessionHasErrors(['phone' => 'Téléphone ou mot de passe incorrect.']);
        $this->post('/bureau', ['phone' => '77 999 99 99', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Téléphone ou mot de passe incorrect.']);
        $this->assertFalse(Auth::guard('staff')->check());
    }

    public function test_a_disabled_account_cannot_log_in(): void
    {
        Staff::query()->update(['active' => false]);

        $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Téléphone ou mot de passe incorrect.']);
    }

    public function test_five_failures_block_the_number_for_fifteen_minutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => 'mauvais']);
        }

        $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Trop d’essais. Réessayez dans 15 minutes.']);
        $this->assertFalse(Auth::guard('staff')->check());

        $this->travel(16)->minutes();
        $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => self::PASSWORD])->assertRedirect('/coord');
    }

    public function test_successful_logins_do_not_count(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/bureau', ['phone' => '77 000 00 02', 'password' => self::PASSWORD])->assertRedirect('/coord');
            $this->post('/deconnexion')->assertRedirect('/bureau');
        }
    }

    public function test_a_disabled_account_is_logged_out_on_its_next_request(): void
    {
        $staff = $this->asStaff();
        $this->get('/coord')->assertOk();

        $staff->update(['active' => false]);

        $this->get('/coord')->assertRedirect('/bureau');
        $this->assertFalse(Auth::guard('staff')->check());
        $this->get('/bureau')->assertSee('Ce compte est désactivé. Voyez avec l’administrateur.');
    }

    public function test_guests_and_clients_cannot_open_the_office(): void
    {
        $this->get('/coord')->assertRedirect('/bureau');
        $this->get('/coord/etat')->assertRedirect('/bureau');
        $this->post('/coord/collectes/attribuer')->assertRedirect('/bureau');

        $this->actingAs($this->unpaidClient(), 'client');
        $this->get('/coord')->assertRedirect('/bureau');
    }

    public function test_the_office_address_is_never_linked_on_client_pages(): void
    {
        foreach (['/', '/retrouver', '/conditions'] as $page) {
            $this->get($page)->assertDontSee('/bureau')->assertDontSee('/coord');
        }
        $this->actingAs($this->activeClient(), 'client');
        $this->get('/client')->assertDontSee('/bureau')->assertDontSee('/coord');
        $this->get('/client/collecte')->assertDontSee('/bureau');
    }

    public function test_logout_from_the_office_goes_back_to_the_login(): void
    {
        $this->asStaff();

        $this->post('/deconnexion')->assertRedirect('/bureau');
        $this->assertFalse(Auth::guard('staff')->check());
    }
}
