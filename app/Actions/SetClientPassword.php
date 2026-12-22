<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Staff;
use Illuminate\Validation\ValidationException;

/**
 * Le bureau donne un nouveau mot de passe à un client (oubli, ou client inscrit avant la connexion par mot de passe).
 * Le client est déconnecté de ses autres appareils (jeton « se souvenir » renouvelé). Le mot de passe n'est jamais journalisé.
 */
class SetClientPassword
{
    public function handle(Staff $staff, Client $client, string $password): void
    {
        $min = (int) config('fott.client_password_min');
        if (mb_strlen($password) < $min) {
            throw ValidationException::withMessages(['client_password' => 'Le mot de passe doit faire au moins '.$min.' caractères.']);
        }

        $client->password = $password;
        $client->setRememberToken(null);
        $client->save();

        AuditLog::record('Mot de passe client changé', $staff, $client);
    }
}
