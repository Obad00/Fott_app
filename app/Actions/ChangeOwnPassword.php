<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Staff;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * « Mon profil » : la personne connectée (client ou bureau) change son propre mot de passe.
 * Mot de passe actuel obligatoire (sauf client qui n'en a pas encore). Longueur minimale :
 * 10 pour le bureau (ManageTeam::MIN_PASSWORD), config fott.client_password_min pour les clients.
 * Le jeton « se souvenir » est renouvelé : les autres appareils devront se reconnecter.
 * Le mot de passe n'est jamais journalisé.
 */
class ChangeOwnPassword
{
    public function handle(Client|Staff $user, string $current, string $new, string $confirmation): void
    {
        if ($user->password !== null && ! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Le mot de passe actuel n’est pas bon.']);
        }

        $min = $user instanceof Staff ? ManageTeam::MIN_PASSWORD : (int) config('fott.client_password_min');
        if (mb_strlen($new) < $min) {
            throw ValidationException::withMessages(['new_password' => 'Le nouveau mot de passe doit faire au moins '.$min.' caractères.']);
        }
        if ($new !== $confirmation) {
            throw ValidationException::withMessages(['new_password' => 'Les deux mots de passe sont différents.']);
        }

        $user->password = $new;
        $user->setRememberToken(null);
        $user->save();

        AuditLog::record('Mot de passe changé (profil)', $user, $user);
    }
}
