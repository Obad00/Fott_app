<?php

namespace App\Actions;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Équipe du bureau (Administrateur seulement) : création, rôle, mot de passe (10 caractères minimum),
 * désactivation. Impossible de désactiver ou de rétrograder le dernier administrateur actif.
 * Un changement de mot de passe déconnecte les autres sessions de cette personne (middleware auth.session).
 *
 * Verrous : les administrateurs actifs (table staff, à part de la chaîne client), par id.
 */
class ManageTeam
{
    public const MIN_PASSWORD = 10;

    public function create(Staff $admin, string $name, string $phone, StaffRole $role, string $password): Staff
    {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);
        if (Staff::where('phone', $normalized)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Ce numéro a déjà un compte.']);
        }
        $this->checkPassword($password);

        $staff = Staff::create(['name' => trim($name), 'phone' => $normalized, 'role' => $role, 'password' => $password, 'active' => true]);
        AuditLog::record('Compte bureau créé', $admin, $staff, null, ['rôle' => $role->value]);

        return $staff;
    }

    /** Change le rôle, l'état et/ou le mot de passe. Motif obligatoire (sauf pour un simple mot de passe). */
    public function update(Staff $admin, Staff $target, StaffRole $role, bool $active, ?string $newPassword, ?string $reason): Staff
    {
        $changesAccess = $role !== $target->role || $active !== $target->active;
        if ($changesAccess && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        if ($newPassword !== null && $newPassword !== '') {
            $this->checkPassword($newPassword);
        }

        return DB::transaction(function () use ($admin, $target, $role, $active, $newPassword, $reason) {
            $admins = Staff::where('role', StaffRole::Admin)->where('active', true)->orderBy('id')->lockForUpdate()->get();
            $target = Staff::whereKey($target->id)->lockForUpdate()->firstOrFail();

            $losesAdmin = $target->role === StaffRole::Admin && $target->active && ($role !== StaffRole::Admin || ! $active);
            if ($losesAdmin && $admins->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'Impossible : c’est le dernier administrateur actif.']);
            }

            $before = ['rôle' => $target->role->value, 'actif' => $target->active];
            $target->role = $role;
            $target->active = $active;
            if ($newPassword !== null && $newPassword !== '') {
                $target->password = $newPassword;
            }
            $target->save();

            if ($before !== ['rôle' => $role->value, 'actif' => $active]) {
                AuditLog::record('Compte bureau modifié', $admin, $target, trim((string) $reason), ['avant' => $before, 'après' => ['rôle' => $role->value, 'actif' => $active]]);
            }
            if ($newPassword !== null && $newPassword !== '') {
                AuditLog::record('Mot de passe changé', $admin, $target, $reason ? trim($reason) : null);
            }

            return $target;
        });
    }

    private function checkPassword(string $password): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            throw ValidationException::withMessages(['password' => 'Le mot de passe doit faire au moins '.self::MIN_PASSWORD.' caractères.']);
        }
    }
}
