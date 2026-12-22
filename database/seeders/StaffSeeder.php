<?php

namespace Database\Seeders;

use App\Actions\ManageTeam;
use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Phone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Membres du bureau FOTT confirmés par le client (docs/mise-en-ligne.md). Utilisable en production.
 *
 * Ne crée que les comptes qui manquent : un compte existant (mot de passe, rôle, état) n'est jamais modifié.
 * Mot de passe de départ : STAFF_INITIAL_PASSWORD dans .env (10 caractères minimum). S'il est vide, un mot
 * de passe aléatoire est tiré pour chaque compte et affiché UNE SEULE FOIS dans la console.
 * Chaque personne le change ensuite dans Équipe (l'administrateur peut le faire pour tout le monde).
 */
class StaffSeeder extends Seeder
{
    /** [prénom et nom, téléphone, rôle] */
    public const MEMBERS = [
        ['Stéphane Mancabo', '78 431 95 95', StaffRole::Admin],
        ['Aminata Mendes', '78 156 01 56', StaffRole::Coordinator],
    ];

    public function run(): void
    {
        $shared = config('fott.staff_initial_password');
        $shared = is_string($shared) && trim($shared) !== '' ? $shared : null;
        if ($shared !== null && mb_strlen($shared) < ManageTeam::MIN_PASSWORD) {
            throw new RuntimeException('StaffSeeder arrêté : STAFF_INITIAL_PASSWORD fait moins de '.ManageTeam::MIN_PASSWORD.' caractères. Allongez-le dans .env.');
        }

        foreach (self::MEMBERS as [$name, $phone, $role]) {
            $normalized = Phone::normalize($phone) ?? throw new RuntimeException('Numéro invalide : '.$phone);
            if (Staff::where('phone', $normalized)->exists()) {
                $this->command?->line("Compte déjà présent, inchangé : {$name}.");

                continue;
            }

            $password = $shared ?? Str::password(14, symbols: false);
            $staff = Staff::create(['name' => $name, 'phone' => $normalized, 'password' => $password, 'role' => $role, 'active' => true]);
            AuditLog::record('Compte bureau créé (seeder)', null, $staff, null, ['rôle' => $role->value]);

            $this->command?->info("Compte créé : {$name} ({$phone}) · {$role->value}");
            if ($shared === null) {
                $this->command?->warn("  Mot de passe de départ (affiché une seule fois) : {$password}");
            }
        }
    }
}
