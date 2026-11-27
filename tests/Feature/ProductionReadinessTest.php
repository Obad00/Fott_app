<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\ProductionHardening;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
    }

    private function production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.debug' => true]); // même si le .env se trompe
        ProductionHardening::apply($this->app);
    }

    protected function tearDown(): void
    {
        URL::forceScheme(null);
        parent::tearDown();
    }

    public function test_create_admin_asks_everything_interactively(): void
    {
        $this->assertSame([], Artisan::all()['fott:create-admin']->getDefinition()->getArguments(), 'aucun argument');

        $this->artisan('fott:create-admin')
            ->expectsQuestion('Prénom et nom', 'Awa Ndiaye')
            ->expectsQuestion('Téléphone (ex. 77 123 45 67)', '77 000 00 01')
            ->expectsQuestion('Mot de passe (10 caractères minimum)', 'un-mot-de-passe-solide')
            ->expectsQuestion('Retapez le mot de passe', 'un-mot-de-passe-solide')
            ->expectsOutput('Administrateur créé : Awa Ndiaye (77 000 00 01). Connexion sur /bureau.')
            ->assertSuccessful();

        $staff = Staff::sole();
        $this->assertSame([StaffRole::Admin, '221770000001', true], [$staff->role, $staff->phone, $staff->active]);
        $this->assertTrue(Hash::check('un-mot-de-passe-solide', $staff->password));
        $this->assertTrue(AuditLog::where('action', 'Compte administrateur créé (console)')->exists());
    }

    public function test_create_admin_refuses_bad_input(): void
    {
        $this->artisan('fott:create-admin')->expectsQuestion('Prénom et nom', 'Awa')
            ->expectsQuestion('Téléphone (ex. 77 123 45 67)', '33 820 00 00')
            ->expectsOutput('Écrivez un numéro valide, par exemple 77 123 45 67.')->assertFailed();

        $this->artisan('fott:create-admin')->expectsQuestion('Prénom et nom', 'Awa')
            ->expectsQuestion('Téléphone (ex. 77 123 45 67)', '77 000 00 01')
            ->expectsQuestion('Mot de passe (10 caractères minimum)', 'court')
            ->expectsOutput('Le mot de passe doit faire au moins 10 caractères.')->assertFailed();

        $this->artisan('fott:create-admin')->expectsQuestion('Prénom et nom', 'Awa')
            ->expectsQuestion('Téléphone (ex. 77 123 45 67)', '77 000 00 01')
            ->expectsQuestion('Mot de passe (10 caractères minimum)', 'un-mot-de-passe-solide')
            ->expectsQuestion('Retapez le mot de passe', 'autre-mot-de-passe')
            ->expectsOutput('Les deux mots de passe sont différents.')->assertFailed();

        $this->assertSame(0, Staff::count());
    }

    public function test_production_forces_https_secure_cookies_and_no_debug(): void
    {
        $this->production();

        $this->assertFalse(config('app.debug'));
        $this->assertTrue(config('session.secure'));
        $this->assertTrue(config('session.http_only'));
        $this->assertStringStartsWith('https://', url('/bureau'));

        $this->get('http://localhost/bureau?x=1')->assertStatus(301)->assertRedirect('https://localhost/bureau?x=1');

        // HSTS : 1 semaine par défaut (HSTS_MAX_AGE), réglable.
        $res = $this->get('https://localhost/bureau')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=604800');
        config(['fott.hsts_max_age' => 31536000]);
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $cookies = collect($res->headers->getCookies());
        $this->assertNotEmpty($cookies);
        foreach ($cookies as $cookie) {
            $this->assertTrue($cookie->isSecure(), $cookie->getName().' doit être Secure');
        }
        $this->assertTrue($cookies->first(fn ($c) => $c->getName() === config('session.cookie'))->isHttpOnly(), 'cookie de session HttpOnly');
    }

    public function test_local_and_testing_are_not_forced_to_https(): void
    {
        $this->get('http://localhost/bureau')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_production_env_template_has_no_secret_and_debug_off(): void
    {
        $template = file_get_contents(base_path('.env.production.example'));

        $this->assertStringContainsString("APP_DEBUG=false\n", $template);
        $this->assertStringContainsString("APP_ENV=production\n", $template);
        $this->assertStringContainsString("LOG_CHANNEL=daily\nLOG_DAILY_DAYS=14\n", $template);
        $this->assertStringContainsString("HSTS_MAX_AGE=604800\n", $template);
        foreach (['APP_KEY', 'DB_PASSWORD', 'DEMO_STAFF_PASSWORD'] as $key) {
            $this->assertMatchesRegularExpression('/^'.$key.'=$/m', $template, $key.' doit être vide');
        }
    }
}
