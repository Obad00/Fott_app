<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use App\Enums\PaymentType;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Overage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Résoudre un problème signalé (résolution obligatoire, journalisée).
 * - Refus de dépassement (ou de sa hausse) : 3 choix, sur la part refusée seulement.
 *   « accepte » (l'accord couvre tout le dépassement, paiement a_payer pour la différence) ;
 *   « forfait » (poids retenu = forfait restant + kilos déjà acceptés, surplus refusé rendu) ;
 *   « geste » (geste commercial : la part refusée est offerte, motif obligatoire).
 * - Livraison contestée : le passage passe à « livré ».
 *
 * Verrous (règle commune) : 1) l'abonnement du passage (refus), 2) le passage, 4) ses paiements ;
 * le problème est relu APRÈS ces verrous (deux résolutions simultanées passent l'une après l'autre).
 * Problème sans passage : 5) le problème seul.
 */
class ResolveIncident
{
    public const CHOICES = [
        'accepte' => 'Le client accepte le dépassement',
        'forfait' => 'Seulement le forfait (surplus rendu)',
        'geste' => 'Geste commercial (dépassement offert)',
    ];

    public function __construct(private Overage $overage) {}

    public function handle(Staff $staff, Incident $incident, string $resolution, ?string $choice = null): Incident
    {
        $resolution = trim($resolution);
        if ($resolution === '') {
            throw ValidationException::withMessages(['resolution' => 'Écrivez ce qui a été fait.']);
        }
        $isRefusal = $incident->category === IncidentCategory::Refused && $incident->cycle_id;
        if ($isRefusal && ! array_key_exists((string) $choice, self::CHOICES)) {
            throw ValidationException::withMessages(['choice' => 'Choisissez la suite donnée au dépassement.']);
        }

        // Lu AVANT la transaction : dans la transaction, les verrous doivent être les premières lectures.
        $subscriptionId = $incident->cycle_id ? Cycle::whereKey($incident->cycle_id)->value('subscription_id') : null;

        return DB::transaction(function () use ($staff, $incident, $resolution, $choice, $isRefusal, $subscriptionId) {
            $cycle = $subscription = null;
            if ($incident->cycle_id) {
                $subscription = $isRefusal ? Subscription::whereKey($subscriptionId)->lockForUpdate()->firstOrFail() : null;
                $cycle = Cycle::whereKey($incident->cycle_id)->lockForUpdate()->firstOrFail();
                $incident = Incident::findOrFail($incident->id); // relu après les verrous
            } else {
                $incident = Incident::whereKey($incident->id)->lockForUpdate()->firstOrFail();
            }
            if ($incident->status !== IncidentStatus::Open) {
                throw ValidationException::withMessages(['resolution' => 'Ce problème est déjà résolu.']);
            }

            $label = $resolution;
            if ($isRefusal) {
                $label = self::CHOICES[$choice].' : '.$resolution;
                $this->applyRefusalChoice($staff, $subscription, $cycle, $choice, $resolution);
            }

            $incident->update(['status' => IncidentStatus::Resolved, 'resolution' => $label, 'resolved_by' => $staff->id, 'resolved_at' => now()]);
            AuditLog::record('Problème résolu', $staff, $incident, $label);

            if ($incident->category === IncidentCategory::ContestedDelivery && $cycle && $cycle->step === CycleStep::DroppedOff) {
                $cycle->update(['step' => CycleStep::Delivered, 'delivered_at' => now()]);
                AuditLog::record('Livraison confirmée après contestation', $staff, $cycle, $resolution);
            }

            return $incident;
        });
    }

    private function applyRefusalChoice(Staff $staff, Subscription $subscription, Cycle $cycle, string $choice, string $reason): void
    {
        $weighed = $cycle->weighed_kg ?? $cycle->weight_kg;

        if ($choice === 'accepte') {
            $this->overage->apply($staff, $subscription, $cycle, $weighed, true, closeRefusal: false);

            return;
        }

        $over = $cycle->overage_kg;
        $acceptedKg = min($over, $cycle->overage_accepted_kg);
        $refused = $over - $acceptedKg;
        $payments = Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->lockForUpdate()->get();

        if ($choice === 'forfait') {
            // Poids retenu = forfait restant + kilos déjà acceptés ; le surplus refusé est rendu sans être lavé.
            $cycle->update(['weight_kg' => max(0, $weighed - $refused), 'overage_kg' => $acceptedKg, 'overage_accepted' => $acceptedKg > 0 ? true : null]);
            AuditLog::record('Seulement le forfait', $staff, $cycle, $reason, ['pesé' => $weighed, 'retenu' => $cycle->weight_kg, 'surplus_rendu' => $refused]);
        } else {
            $cycle->update(['overage_kg' => $acceptedKg, 'overage_accepted' => $acceptedKg > 0 ? true : null]);
            AuditLog::record('Geste commercial', $staff, $cycle, $reason, ['dépassement_offert_kg' => $refused]);
        }
        $this->overage->setDue($staff, $cycle, $payments, Overage::due($cycle));
    }
}
