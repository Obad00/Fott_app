<?php

namespace App\Actions;

use App\Models\Client;
use App\Models\LoginCode;
use App\Support\Phone;
use App\Support\Throttle;
use Illuminate\Validation\ValidationException;

/**
 * « Retrouver mon espace », étape 1 : crée un code à 6 chiffres si le numéro est inscrit.
 * La réponse est la même que le numéro soit inscrit ou non (on ne révèle pas qui est client).
 *
 * V1 : le bureau lit le code sur la page Aujourd'hui (carte « Codes de connexion ») et le transmet.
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

        // Le code n'est écrit nulle part (ni log ni réponse) : le bureau le lit sur la page Aujourd'hui.
        LoginCode::issue($normalized, $ip);
    }
}
