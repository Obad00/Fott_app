<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Client;
use App\Support\Phone;
use App\Support\Throttle;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Connexion client : téléphone + mot de passe (remplace pour l'instant le code à 6 chiffres).
 * Limites : 5 échecs par numéro en 15 minutes (config/fott.php › rate_limits.client_login) et la limite large par IP.
 * Seuls les échecs comptent.
 * Le message d'erreur est le même que le numéro existe ou non, et qu'il ait un mot de passe ou non.
 *
 * Renvoie le client si le mot de passe est bon, même s'il n'a pas encore payé : c'est au contrôleur
 * de vérifier hasPaid() (il montre alors la page de paiement au lieu de l'espace client).
 */
class AuthenticateClient
{
    public function handle(string $phone, string $password, ?string $ip): Client
    {
        $normalized = Phone::normalize($phone);
        $c = config('fott.rate_limits.client_login');
        $limits = Throttle::limitsFor('client-login', null, $ip);
        $phoneKey = 'client-login:phone:'.($normalized ?? preg_replace('/\D+/', '', $phone));
        $limits[] = ['key' => $phoneKey, 'max' => $c['max'], 'seconds' => $c['minutes'] * 60];
        foreach ($limits as $l) {
            if (RateLimiter::tooManyAttempts($l['key'], $l['max'])) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($l['key']) / 60));
                throw ValidationException::withMessages(['phone' => 'Trop d’essais. Réessayez dans '.$minutes.' minute'.($minutes > 1 ? 's' : '').'.']);
            }
        }

        $client = $normalized ? Client::where('phone', $normalized)->first() : null;
        // Hash::check même sans compte ni mot de passe : même temps de réponse.
        $ok = Hash::check($password, $client?->password ?? '$2y$12$'.str_repeat('a', 53));

        if (! $client || ! $client->password || ! $ok) {
            foreach ($limits as $l) {
                RateLimiter::hit($l['key'], $l['seconds']);
            }
            throw ValidationException::withMessages(['phone' => 'Téléphone ou mot de passe incorrect.']);
        }

        RateLimiter::clear($phoneKey);
        AuditLog::record('Connexion client', $client, $client);

        return $client;
    }
}
