<?php

namespace App\Actions;

use App\Models\Client;
use App\Models\LoginCode;
use App\Support\Phone;
use App\Support\Throttle;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * « Retrouver mon espace », étape 1 : crée un code à 6 chiffres si le numéro est inscrit.
 * La réponse est la même que le numéro soit inscrit ou non (on ne révèle pas qui est client).
 *
 * V1 : le bureau lit le code (LOT 2) et le transmet. Pour la démo, et UNIQUEMENT en APP_ENV=local,
 * le code est écrit dans le log Laravel. Jamais en production (test LoginCodeLocalLogTest).
 */
class RequestLoginCode
{
    public function handle(string $phone, ?string $ip): void
    {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);

        // Limite principale par numéro, limite large par IP (config/fott.php › rate_limits).
        Throttle::attempt('login-code', $normalized, $ip, 'phone', 'Trop de demandes. Réessayez dans {minutes}.');

        if (! Client::where('phone', $normalized)->exists()) {
            return;
        }

        [, $plain] = LoginCode::issue($normalized, $ip);

        if (app()->environment('local')) {
            Log::info('[DÉMO LOCAL] Code de connexion pour le '.Phone::format($normalized).' : '.$plain);
        }
    }
}
