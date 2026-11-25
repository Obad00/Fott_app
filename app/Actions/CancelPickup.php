<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Cycle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Annuler une collecte : possible tant que le passage est « planifie » et que le créneau n'a pas commencé.
 * Le passage est rendu au client (une collecte annulée ne compte pas dans la période).
 *
 * Verrous (règle commune, voir app/Actions/README.md) : 2) le passage.
 */
class CancelPickup
{
    public function handle(Client $client, Cycle $cycle): Cycle
    {
        if ($cycle->client_id !== $client->id) {
            throw new AuthorizationException('Cette collecte ne vous appartient pas.');
        }

        return DB::transaction(function () use ($client, $cycle) {
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if ($cycle->step !== CycleStep::Planned) {
                throw ValidationException::withMessages(['cancel' => 'Cette collecte ne peut plus être annulée.']);
            }
            if ($cycle->slot->startsAt($cycle->pickup_date)->lte(now())) {
                throw ValidationException::withMessages(['cancel' => 'Le créneau a commencé : appelez FOTT pour annuler.']);
            }

            $cycle->update([
                'step' => CycleStep::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => 'Annulée par le client',
            ]);

            AuditLog::record('Collecte annulée', $client, $cycle, 'Annulée par le client');

            return $cycle;
        });
    }
}
