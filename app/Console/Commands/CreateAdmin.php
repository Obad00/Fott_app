<?php

namespace App\Console\Commands;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Phone;
use Illuminate\Console\Command;

/**
 * php artisan fott:create-admin — crée le premier compte Administrateur (mise en ligne).
 * Nom, téléphone et mot de passe sont DEMANDÉS (jamais en argument : ils resteraient dans
 * l'historique du terminal). Le mot de passe est saisi deux fois, sans être affiché.
 */
class CreateAdmin extends Command
{
    protected $signature = 'fott:create-admin';

    protected $description = 'Créer un compte Administrateur du bureau (questions interactives).';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Prénom et nom'));
        if ($name === '') {
            $this->error('Le nom est obligatoire.');

            return self::FAILURE;
        }

        $phone = Phone::normalize((string) $this->ask('Téléphone (ex. 77 123 45 67)'));
        if (! $phone) {
            $this->error('Écrivez un numéro valide, par exemple 77 123 45 67.');

            return self::FAILURE;
        }
        if (Staff::where('phone', $phone)->exists()) {
            $this->error('Ce numéro a déjà un compte.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Mot de passe (10 caractères minimum)');
        if (mb_strlen($password) < 10) {
            $this->error('Le mot de passe doit faire au moins 10 caractères.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Retapez le mot de passe')) {
            $this->error('Les deux mots de passe sont différents.');

            return self::FAILURE;
        }

        $staff = Staff::create(['name' => $name, 'phone' => $phone, 'password' => $password, 'role' => StaffRole::Admin, 'active' => true]);
        AuditLog::record('Compte administrateur créé (console)', null, $staff);

        $this->info('Administrateur créé : '.$staff->name.' ('.Phone::format($phone).'). Connexion sur /bureau.');

        return self::SUCCESS;
    }
}
