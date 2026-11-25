<?php

namespace Tests\Feature\Models;

use App\Models\Client;
use App\Models\LoginCode;
use App\Models\Staff;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginCodeTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '77 123 45 67';

    public function test_issued_code_is_hashed_and_stored_encrypted(): void
    {
        [$code, $plain] = LoginCode::issue(self::PHONE, '127.0.0.1');
        $raw = DB::table('login_codes')->find($code->id);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $plain);
        $this->assertSame('221771234567', $raw->phone);
        $this->assertTrue(Hash::check($plain, $raw->code_hash));
        $this->assertStringNotContainsString($plain, $raw->code_encrypted);
        $this->assertTrue($code->expires_at->between(now()->addMinutes(14), now()->addMinutes(15)));
    }

    public function test_verification_uses_only_the_hash(): void
    {
        [$code, $plain] = LoginCode::issue(self::PHONE);
        // Si la copie chiffrée servait à vérifier, ce faux code passerait.
        $wrong = $plain === '000000' ? '111111' : '000000';
        $code->forceFill(['code_encrypted' => $wrong])->save();

        $this->assertFalse($code->fresh()->verify($wrong));
        $this->assertTrue($code->fresh()->verify($plain));
    }

    public function test_used_code_forgets_its_readable_copy_and_cannot_be_reused(): void
    {
        [$code, $plain] = LoginCode::issue(self::PHONE);

        $this->assertTrue($code->verify($plain));
        $this->assertNotNull($code->fresh()->used_at);
        $this->assertNull(DB::table('login_codes')->find($code->id)->code_encrypted);
        $this->assertFalse($code->fresh()->verify($plain));
    }

    public function test_code_is_blocked_after_five_wrong_attempts(): void
    {
        [$code, $plain] = LoginCode::issue(self::PHONE);
        $wrong = $plain === '999999' ? '888888' : '999999';

        for ($i = 1; $i <= 4; $i++) {
            $this->assertFalse($code->verify($wrong));
            $this->assertNotNull(DB::table('login_codes')->find($code->id)->code_encrypted, "essai $i");
        }
        $this->assertFalse($code->verify($wrong)); // 5e essai : bloqué

        $this->assertSame(5, $code->fresh()->attempts);
        $this->assertNull(DB::table('login_codes')->find($code->id)->code_encrypted);
        $this->assertFalse($code->fresh()->verify($plain), 'le bon code ne passe plus une fois bloqué');
    }

    public function test_expired_code_fails_and_its_readable_copy_is_purged(): void
    {
        [$checked, $plain] = LoginCode::issue(self::PHONE);
        [$untouched] = LoginCode::issue('77 000 00 99');

        $this->travel(16)->minutes();

        $this->assertFalse($checked->fresh()->verify($plain));
        $this->assertNull(DB::table('login_codes')->find($checked->id)->code_encrypted);

        $this->assertNotNull(DB::table('login_codes')->find($untouched->id)->code_encrypted);
        $this->assertSame(1, LoginCode::purgeReadableCodes());
        $this->assertNull(DB::table('login_codes')->find($untouched->id)->code_encrypted);
    }

    public function test_purge_runs_every_minute_from_the_scheduler(): void
    {
        $names = collect(app(Schedule::class)->events())->map->description;

        $this->assertContains('login-codes:purge-readable', $names);
    }

    public function test_new_code_invalidates_previous_codes_of_the_same_number(): void
    {
        [$old, $oldPlain] = LoginCode::issue(self::PHONE);
        [$other] = LoginCode::issue('77 000 00 99');
        [$new, $newPlain] = LoginCode::issue('+221 77 123 45 67');

        $this->assertNull(DB::table('login_codes')->find($old->id)->code_encrypted);
        $this->assertFalse($old->fresh()->verify($oldPlain));
        $this->assertTrue(LoginCode::latestUsableFor(self::PHONE)->is($new));
        $this->assertTrue($other->fresh()->isUsable(), 'un autre numéro n\'est pas touché');
        $this->assertTrue($new->fresh()->verify($newPlain));
    }

    public function test_only_active_staff_can_read_the_code(): void
    {
        [$code, $plain] = LoginCode::issue(self::PHONE);
        $staff = Staff::factory()->create();
        $inactive = Staff::factory()->inactive()->create();
        $client = Client::factory()->create(['phone' => self::PHONE]);

        $this->assertTrue(Gate::forUser($staff)->allows('read-login-code'));
        $this->assertFalse(Gate::forUser($client)->allows('read-login-code'));
        $this->assertFalse(Gate::forUser($inactive)->allows('read-login-code'));

        $this->assertSame($plain, $code->fresh()->codeForStaff($staff));
        $this->assertNull($code->fresh()->codeForStaff($inactive));

        $code->verify($plain);
        $this->assertNull($code->fresh()->codeForStaff($staff), 'plus lisible une fois utilisé');
    }

    public function test_code_never_appears_in_serialization_or_logs(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });

        [$code, $plain] = LoginCode::issue(self::PHONE);
        $code->verify('000000');

        $json = $code->fresh()->toJson();
        $this->assertStringNotContainsString($plain, $json);
        $this->assertArrayNotHasKey('code_encrypted', $code->toArray());
        $this->assertArrayNotHasKey('code_hash', $code->toArray());
        foreach ($logged as $line) {
            $this->assertStringNotContainsString($plain, $line);
        }
    }
}
