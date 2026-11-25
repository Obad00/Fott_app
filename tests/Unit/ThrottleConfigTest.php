<?php

namespace Tests\Unit;

use App\Support\Throttle;
use Tests\TestCase;

/** Valeurs finales des limites de débit (CGNAT : limite principale par numéro, IP large, pas de plafond journalier). */
class ThrottleConfigTest extends TestCase
{
    public function test_final_values(): void
    {
        $this->assertSame([
            ['key' => 'signup:phone:221771234567', 'max' => 3, 'seconds' => 600],
            ['key' => 'signup:ip-minute:1.2.3.4', 'max' => 10, 'seconds' => 60],
            ['key' => 'signup:ip-hour:1.2.3.4', 'max' => 100, 'seconds' => 3600],
        ], Throttle::limitsFor('signup', '77 123 45 67', '1.2.3.4'));

        $this->assertSame(['login-code:phone:221771234567', 'login-code:ip-minute:1.2.3.4', 'login-code:ip-hour:1.2.3.4'],
            array_column(Throttle::limitsFor('login-code', '+221 77 123 45 67', '1.2.3.4'), 'key'));

        // Aucune limite de plus d'une heure.
        foreach (Throttle::limitsFor('signup', '771234567', '1.2.3.4') as $limit) {
            $this->assertLessThanOrEqual(3600, $limit['seconds']);
        }
    }
}
