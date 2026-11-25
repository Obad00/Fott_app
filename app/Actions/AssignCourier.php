<?php

namespace App\Actions;

use App\Enums\CourierStatus;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attribuer un livreur à un passage en cours (ou le changer). Seuls les livreurs actifs.
 * Un changement de livreur est journalisé avec l'ancien et le nouveau.
 *
 * Verrous (règle commune, voir app/Actions/README.md) : 2) le passage. En groupe : un passage à la fois,
 * par id croissant, chacun dans sa propre transaction (un passage refusé ne bloque pas les autres).
 */
class AssignCourier
{
    public function handle(Staff $staff, Cycle $cycle, Courier $courier): Cycle
    {
        $this->ensureActive($courier);

        return DB::transaction(function () use ($staff, $cycle, $courier) {
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if (! $cycle->step->isOpen()) {
                throw ValidationException::withMessages(['livreur_id' => 'Le passage '.$cycle->reference.' est terminé.']);
            }
            if ($cycle->courier_id === $courier->id) {
                return $cycle;
            }

            $previous = $cycle->courier_id ? Courier::find($cycle->courier_id) : null;
            $cycle->update(['courier_id' => $courier->id]);

            AuditLog::record($previous ? 'Livreur changé' : 'Livreur attribué', $staff, $cycle, null, $previous
                ? ['avant' => $previous->name, 'après' => $courier->name]
                : ['livreur' => $courier->name]);

            return $cycle;
        });
    }

    /**
     * Attribution groupée (« Tout donner à… »). Les passages impossibles sont ignorés et renvoyés,
     * sans bloquer les autres.
     *
     * @param  list<int>  $cycleIds
     * @return array{assigned: list<Cycle>, skipped: list<string>} skipped = références ignorées
     */
    public function many(Staff $staff, array $cycleIds, Courier $courier): array
    {
        $this->ensureActive($courier); // livreur inactif : rien n'est attribué

        $assigned = $skipped = [];
        foreach (Cycle::whereIn('id', $cycleIds)->orderBy('id')->get() as $cycle) {
            try {
                $assigned[] = $this->handle($staff, $cycle, $courier);
            } catch (ValidationException) {
                $skipped[] = $cycle->reference; // passage terminé : ignoré, les autres continuent
            }
        }

        return ['assigned' => $assigned, 'skipped' => $skipped];
    }

    private function ensureActive(Courier $courier): void
    {
        if ($courier->status !== CourierStatus::Active) {
            throw ValidationException::withMessages(['livreur_id' => 'Ce livreur n’est pas actif.']);
        }
    }
}
