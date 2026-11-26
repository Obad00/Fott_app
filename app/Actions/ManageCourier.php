<?php

namespace App\Actions;

use App\Enums\CourierStatus;
use App\Enums\Transport;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Quartier;
use App\Models\Staff;
use App\Support\Phone;
use Illuminate\Validation\ValidationException;

/**
 * Livreurs gérés par le bureau (V1, sans connexion livreur) : ajout, désactivation (motif), réactivation.
 * Un livreur désactivé ne peut plus être attribué ; ses passages en cours gardent son nom et restent visibles.
 */
class ManageCourier
{
    public function create(Staff $staff, string $name, string $phone, ?int $quartierId, Transport $transport): Courier
    {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);
        if (Courier::where('phone', $normalized)->exists()) {
            throw ValidationException::withMessages(['phone' => 'Ce numéro est déjà celui d’un livreur.']);
        }
        if ($quartierId && ! Quartier::whereKey($quartierId)->exists()) {
            throw ValidationException::withMessages(['quartier_id' => 'Choisissez un quartier.']);
        }

        $courier = Courier::create([
            'name' => trim($name), 'phone' => $normalized, 'quartier_id' => $quartierId,
            'transport' => $transport, 'status' => CourierStatus::Active,
        ]);
        AuditLog::record('Livreur ajouté', $staff, $courier);

        return $courier;
    }

    public function setStatus(Staff $staff, Courier $courier, CourierStatus $status, ?string $reason): Courier
    {
        if ($status === CourierStatus::Disabled && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire pour désactiver.']);
        }
        if ($courier->status === $status) {
            return $courier;
        }
        $before = $courier->status;
        $courier->update(['status' => $status]);
        AuditLog::record($status === CourierStatus::Disabled ? 'Livreur désactivé' : 'Livreur réactivé', $staff, $courier, $reason ? trim($reason) : null, ['avant' => $before->value, 'après' => $status->value]);

        return $courier;
    }
}
