<?php

namespace App\Actions;

use App\Enums\ActorType;
use App\Enums\CallResult;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Appel de confirmation d'un passage « livré, à confirmer » (remis) :
 * - confirmé : « livré » ;
 * - pas de réponse : reste à confirmer (« Rappeler ») ;
 * - il conteste : problème « livraison contestée » ouvert ; le passage reste « remis » mais sort de la
 *   carte « Livraisons à confirmer » ; il passe à « livré » quand le problème est résolu.
 *
 * Verrous (règle commune) : 2) le passage ; le problème est créé ensuite.
 */
class ConfirmDeliveryByCall
{
    public function handle(Staff $staff, Cycle $cycle, CallResult $result, ?string $note = null): Cycle
    {
        return DB::transaction(function () use ($staff, $cycle, $result, $note) {
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if ($cycle->step !== CycleStep::DroppedOff) {
                throw ValidationException::withMessages(['outcome' => $cycle->reference.' n’est pas à confirmer.']);
            }
            if ($cycle->call_result === CallResult::Disputed) {
                throw ValidationException::withMessages(['outcome' => 'Livraison contestée : résolvez le problème signalé.']);
            }

            $note = $note !== null && trim($note) !== '' ? trim($note) : null;
            $cycle->fill(['call_result' => $result, 'called_at' => now(), 'called_by' => $staff->id]);

            if ($result === CallResult::Confirmed) {
                $cycle->fill(['step' => CycleStep::Delivered, 'delivered_at' => now()])->save();
                AuditLog::record('Livraison confirmée par appel', $staff, $cycle, $note ?? 'Client joint par téléphone');
            } elseif ($result === CallResult::NoAnswer) {
                $cycle->save();
                AuditLog::record('Appel sans réponse', $staff, $cycle, $note);
            } else {
                $cycle->save();
                $incident = Incident::create([
                    'cycle_id' => $cycle->id,
                    'client_id' => $cycle->client_id,
                    'category' => IncidentCategory::ContestedDelivery,
                    'description' => $note ?? 'Le client conteste la livraison.',
                    'reported_by_type' => ActorType::Staff,
                    'reported_by_id' => $staff->id,
                ]);
                AuditLog::record('Livraison contestée', $staff, $incident, $note);
            }

            return $cycle;
        });
    }
}
