<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\PaymentType;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Payment;
use App\Models\Staff;
use App\Support\Overage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Changer l'étape à la main » (en cas d'erreur seulement) : motif obligatoire, journalisé.
 * Vers « Annulé » :
 * - pas encore récupéré : le passage est rendu au client automatiquement ;
 * - déjà récupéré : il reste compté, sauf si « Rendre le passage au client » est coché ;
 * - les kilos d'un passage annulé ne comptent plus ; un dépassement « a_payer » passe à « annule »,
 *   un dépassement déjà « recu » n'est pas remboursé automatiquement (écart journalisé).
 *
 * Verrous (règle commune) : 2) le passage, 4) ses paiements.
 */
class CorrectCycleStep
{
    public function __construct(private Overage $overage) {}

    public function handle(Staff $staff, Cycle $cycle, CycleStep $target, string $reason, bool $returnPassage = false): Cycle
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }

        return DB::transaction(function () use ($staff, $cycle, $target, $reason, $returnPassage) {
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();
            $before = $cycle->step;

            if ($target === $before) {
                throw ValidationException::withMessages(['status' => 'Le passage est déjà à cette étape.']);
            }
            if ($target === CycleStep::Planned && Cycle::where('client_id', $cycle->client_id)->where('id', '!=', $cycle->id)->where('step', CycleStep::Planned)->exists()) {
                throw ValidationException::withMessages(['status' => 'Ce client a déjà une autre collecte prévue.']);
            }

            $data = ['avant' => $before->value, 'après' => $target->value];

            if ($target === CycleStep::Cancelled) {
                $pickedUp = $cycle->picked_up_at !== null || $cycle->weighed_kg !== null;
                $kept = $pickedUp && ! $returnPassage;
                $cycle->fill(['step' => $target, 'cancelled_at' => now(), 'cancel_reason' => trim($reason), 'passage_kept' => $kept]);
                $data['passage'] = $kept ? 'compté' : 'rendu au client';
                $cycle->save();

                $payments = Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->lockForUpdate()->get();
                $this->overage->setDue($staff, $cycle, $payments, 0);
            } else {
                $cycle->fill(['step' => $target, 'passage_kept' => false, 'cancelled_at' => null, 'cancel_reason' => null]);
                if ($column = $target->timestampColumn()) {
                    $cycle->{$column} ??= now();
                }
                $cycle->save();
            }

            AuditLog::record('Étape corrigée', $staff, $cycle, trim($reason), $data);

            return $cycle;
        });
    }
}
