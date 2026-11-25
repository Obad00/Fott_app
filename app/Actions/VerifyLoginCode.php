<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\LoginCode;
use App\Support\Phone;
use App\Support\Throttle;
use Illuminate\Validation\ValidationException;

/**
 * « Retrouver mon espace », étape 2 : vérifie le code (uniquement par le hash) et renvoie le client.
 * 5 essais par code, puis il est bloqué : il faut en demander un nouveau (lui-même limité par numéro).
 * En plus, une limite large par IP (config/fott.php › rate_limits), tous numéros confondus.
 */
class VerifyLoginCode
{
    public function handle(string $phone, string $code, ?string $ip): Client
    {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['code' => 'Demandez d’abord un code avec votre numéro.']);

        // Par IP seulement : la protection par numéro est le blocage du code après 5 essais.
        Throttle::attempt('login-verify', null, $ip, 'code', 'Trop d’essais. Réessayez dans {minutes}.');

        $loginCode = LoginCode::latestUsableFor($normalized)
            ?? throw ValidationException::withMessages(['code' => 'Ce code n’est plus valable. Demandez un nouveau code.']);

        if (! $loginCode->verify(trim($code))) {
            $left = LoginCode::maxAttempts() - $loginCode->attempts;
            throw ValidationException::withMessages(['code' => $left > 0
                ? 'Ce code n’est pas bon. Il vous reste '.$left.' essai'.($left > 1 ? 's' : '').'.'
                : 'Trop d’essais avec ce code. Demandez un nouveau code.']);
        }

        $client = Client::where('phone', $normalized)->firstOrFail();
        AuditLog::record('Connexion par code', $client, $client);

        return $client;
    }
}
