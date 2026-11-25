<?php

namespace Tests\Feature\Http;

use App\Actions\RequestLoginCode;
use App\Models\AuditLog;
use App\Models\LoginCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\FottFixtures;
use Tests\TestCase;

class RecoverTest extends TestCase
{
    use FottFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSettings();
    }

    /** Envoie le numéro et renvoie le code en clair (relu via la copie chiffrée, comme le bureau). */
    private function requestCode(string $phone = '77 000 11 22'): ?string
    {
        $this->post('/retrouver', ['phone' => $phone])->assertRedirect('/retrouver');

        return LoginCode::latestUsableFor($phone)?->code_encrypted;
    }

    public function test_full_recovery_signs_the_client_in(): void
    {
        $client = $this->activeClient(attrs: ['phone' => '221770001122']);

        $code = $this->requestCode();
        $this->get('/retrouver')->assertSee('Si ce numéro est inscrit, FOTT vous contacte au <b>77 000 11 22</b> avec votre code.', false)
            ->assertDontSee('WhatsApp');

        $this->post('/retrouver/code', ['phone' => '221770001122', 'code' => $code])->assertRedirect('/client');

        $this->assertTrue(Auth::guard('client')->user()->is($client));
        $this->assertTrue(AuditLog::where('action', 'Connexion par code')->exists());
        $this->assertNull(LoginCode::latestUsableFor('221770001122'), 'code consommé');
    }

    public function test_unknown_number_gets_the_same_answer_and_no_code(): void
    {
        $this->post('/retrouver', ['phone' => '77 999 99 99'])->assertRedirect('/retrouver');

        $this->assertSame(0, LoginCode::count());
        $this->get('/retrouver')->assertSee('Si ce numéro est inscrit');
    }

    public function test_wrong_code_tells_how_many_attempts_are_left(): void
    {
        $this->activeClient(attrs: ['phone' => '221770001122']);
        $code = $this->requestCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->post('/retrouver/code', ['phone' => '221770001122', 'code' => $wrong])
            ->assertSessionHasErrors(['code' => 'Ce code n’est pas bon. Il vous reste 4 essais.']);
        $this->assertFalse(Auth::guard('client')->check());
    }

    public function test_code_requests_are_limited_to_three_per_number_per_ten_minutes(): void
    {
        $this->activeClient(attrs: ['phone' => '221770001122']);
        for ($i = 0; $i < 3; $i++) {
            $this->requestCode();
        }

        $this->post('/retrouver', ['phone' => '77 000 11 22'])
            ->assertSessionHasErrors(['phone' => 'Trop de demandes. Réessayez dans 10 minutes.']);
        $this->assertSame(3, LoginCode::count());

        $this->travel(11)->minutes();
        $this->assertNotNull($this->requestCode());
    }

    public function test_code_requests_ip_limit_is_wide_ten_per_minute(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/retrouver', ['phone' => '77 000 00 '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)])->assertSessionHasNoErrors();
        }

        $this->post('/retrouver', ['phone' => '77 000 00 99'])->assertSessionHasErrors('phone');
        $this->travel(61)->seconds();
        $this->post('/retrouver', ['phone' => '77 000 00 99'])->assertSessionHasNoErrors();
    }

    public function test_code_verification_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/retrouver/code', ['phone' => '77 000 00 '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'code' => '123456']);
        }

        $this->post('/retrouver/code', ['phone' => '77 000 00 99', 'code' => '123456'])
            ->assertSessionHasErrors(['code' => 'Trop d’essais. Réessayez dans 1 minute.']);
    }

    private function loggedLines(callable $fn): array
    {
        $lines = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$lines) {
            $lines[] = $e->message;
        });
        $fn();

        return $lines;
    }

    public function test_code_is_written_to_the_log_in_local_only(): void
    {
        $this->activeClient(attrs: ['phone' => '221770001122']);
        $this->app->detectEnvironment(fn () => 'local');

        $lines = $this->loggedLines(fn () => app(RequestLoginCode::class)->handle('77 000 11 22', '127.0.0.1'));
        $code = LoginCode::latestUsableFor('221770001122')->code_encrypted;

        $this->assertCount(1, $lines);
        $this->assertStringContainsString($code, $lines[0]);
    }

    public function test_code_is_never_written_to_the_log_in_production(): void
    {
        $this->activeClient(attrs: ['phone' => '221770001122']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue(app()->isProduction());

        $lines = $this->loggedLines(fn () => app(RequestLoginCode::class)->handle('77 000 11 22', '127.0.0.1'));
        $code = LoginCode::latestUsableFor('221770001122')->code_encrypted;

        foreach ($lines as $line) {
            $this->assertStringNotContainsString($code, $line);
        }
        $this->assertSame([], $lines);
    }
}
