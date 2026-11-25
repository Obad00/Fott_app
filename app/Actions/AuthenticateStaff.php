<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Phone;
use App\Support\Throttle;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Connexion du bureau : téléphone + mot de passe. Un compte désactivé est refusé.
 * 5 échecs par numéro en 15 minutes, et la limite large par IP. Seuls les échecs comptent.
 * Le message d'erreur est le même que le numéro existe ou non.
 */
class AuthenticateStaff
{
    public function handle(string $phone, string $password, ?string $ip): Staff
    {
        $normalized = Phone::normalize($phone);
        $c = config('fott.rate_limits.staff_login');
        $limits = Throttle::limitsFor('staff-login', null, $ip);
        $limits[] = ['key' => 'staff-login:phone:'.($normalized ?? preg_replace('/\D+/', '', $phone)), 'max' => $c['max'], 'seconds' => $c['minutes'] * 60];

        foreach ($limits as $l) {
            if (RateLimiter::tooManyAttempts($l['key'], $l['max'])) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($l['key']) / 60));
                throw ValidationException::withMessages(['phone' => 'Trop d’essais. Réessayez dans '.$minutes.' minute'.($minutes > 1 ? 's' : '').'.']);
            }
        }

        $staff = $normalized ? Staff::where('phone', $normalized)->first() : null;
        // Hash::check même si le compte n'existe pas : même temps de réponse.
        $ok = Hash::check($password, $staff?->password ?? '$2y$12$'.str_repeat('a', 53));

        if (! $staff || ! $ok || ! $staff->active) {
            foreach ($limits as $l) {
                RateLimiter::hit($l['key'], $l['seconds']);
            }
            throw ValidationException::withMessages(['phone' => 'Téléphone ou mot de passe incorrect.']);
        }

        RateLimiter::clear(end($limits)['key']);
        $staff->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('Connexion bureau', $staff, $staff);

        return $staff;
    }
}
