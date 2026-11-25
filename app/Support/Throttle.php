<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Limites de débit communes : par numéro (limite principale) et par IP (limite large, CGNAT).
 * Valeurs dans config/fott.php › rate_limits.
 */
final class Throttle
{
    /**
     * Limites qui s'appliquent à une action.
     *
     * @return list<array{key: string, max: int, seconds: int}>
     */
    public static function limitsFor(string $scope, ?string $phone, ?string $ip): array
    {
        $c = config('fott.rate_limits');
        $limits = [];
        if ($phone !== null && $phone !== '') {
            $id = Phone::normalize($phone) ?? preg_replace('/\D+/', '', $phone);
            if ($id !== '') {
                $limits[] = ['key' => "$scope:phone:$id", 'max' => $c['per_phone']['max'], 'seconds' => $c['per_phone']['minutes'] * 60];
            }
        }
        if ($ip) {
            $limits[] = ['key' => "$scope:ip-minute:$ip", 'max' => $c['per_ip_per_minute'], 'seconds' => 60];
            $limits[] = ['key' => "$scope:ip-hour:$ip", 'max' => $c['per_ip_per_hour'], 'seconds' => 3600];
        }

        return $limits;
    }

    /**
     * Compte un essai, ou refuse avec un message en français si une des limites est atteinte.
     * Le message reçoit {minutes} : temps d'attente arrondi à la minute.
     */
    public static function attempt(string $scope, ?string $phone, ?string $ip, string $errorKey, string $message): void
    {
        $limits = self::limitsFor($scope, $phone, $ip);

        foreach ($limits as $l) {
            if (RateLimiter::tooManyAttempts($l['key'], $l['max'])) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($l['key']) / 60));
                throw ValidationException::withMessages([
                    $errorKey => str_replace('{minutes}', $minutes.' minute'.($minutes > 1 ? 's' : ''), $message),
                ]);
            }
        }
        foreach ($limits as $l) {
            RateLimiter::hit($l['key'], $l['seconds']);
        }
    }
}
