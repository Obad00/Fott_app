<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Overage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pesée (le bureau saisit le poids donné par le livreur) : le passage devient « récupéré ».
 * Exige un livreur. Poids en kilos entiers, sans arrondi automatique. Dépassement : voir App\Support\Overage.
 *
 * Verrous (règle commune) : 1) l'abonnement du passage, 2) le passage, puis 4) ses paiements, 5) ses problèmes.
 */
class RecordWeight
{
    public function __construct(private Overage $overage) {}

    public function handle(Staff $staff, Cycle $cycle, int $weight, ?bool $clientAccepts = null): Cycle
    {
        if ($weight < 1) {
            throw ValidationException::withMessages(['weight' => 'Écrivez le poids en kilos (nombre entier).']);
        }

        return DB::transaction(function () use ($staff, $cycle, $weight, $clientAccepts) {
            $subscription = Subscription::whereKey($cycle->subscription_id)->lockForUpdate()->firstOrFail();
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if ($cycle->step !== CycleStep::Planned) {
                throw ValidationException::withMessages(['weight' => 'Ce linge est déjà pesé. Pour changer le poids : « Corriger le poids » dans le détail.']);
            }
            if (! $cycle->courier_id) {
                throw ValidationException::withMessages(['weight' => 'Attribuez d’abord un livreur.']);
            }

            $result = $this->overage->apply($staff, $subscription, $cycle, $weight, $clientAccepts);
            $cycle->update(['step' => CycleStep::PickedUp, 'picked_up_at' => now()]);
            AuditLog::record('Linge récupéré', $staff, $cycle, null, ['poids' => $weight, 'dépassement_kg' => $result['over']]);

            return $cycle;
        });
    }
}
