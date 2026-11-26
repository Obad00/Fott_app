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
 * Corriger le poids (détail du passage) : motif obligatoire, journalisé avec l'avant et l'après.
 * Le dépassement est recalculé au prix figé du passage (voir App\Support\Overage).
 *
 * Verrous (règle commune) : 1) l'abonnement du passage, 2) le passage, 4) ses paiements, 5) ses problèmes.
 */
class CorrectWeight
{
    public function __construct(private Overage $overage) {}

    public function handle(Staff $staff, Cycle $cycle, int $weight, string $reason, ?bool $clientAccepts = null): Cycle
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        if ($weight < 1) {
            throw ValidationException::withMessages(['weight' => 'Écrivez le poids en kilos (nombre entier).']);
        }

        return DB::transaction(function () use ($staff, $cycle, $weight, $reason, $clientAccepts) {
            $subscription = Subscription::whereKey($cycle->subscription_id)->lockForUpdate()->firstOrFail();
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if ($cycle->weighed_kg === null && $cycle->weight_kg === null) {
                throw ValidationException::withMessages(['weight' => 'Ce linge n’est pas encore pesé.']);
            }
            if ($cycle->step === CycleStep::Cancelled) {
                throw ValidationException::withMessages(['weight' => 'Ce passage est annulé.']);
            }

            $before = ['poids' => $cycle->weighed_kg ?? $cycle->weight_kg, 'dépassement_kg' => $cycle->overage_kg];
            $result = $this->overage->apply($staff, $subscription, $cycle, $weight, $clientAccepts);
            AuditLog::record('Poids corrigé', $staff, $cycle, trim($reason), [
                'avant' => $before,
                'après' => ['poids' => $weight, 'dépassement_kg' => $result['over']],
            ]);

            return $cycle;
        });
    }
}
