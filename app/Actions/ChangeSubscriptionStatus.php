<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Staff;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fiche client : pause, reprise, résiliation, « Classer sans suite ». Motif obligatoire, journalisé.
 * - Pause (actif → en_pause) : bloque les nouvelles collectes ; « payé jusqu'au » n'est PAS décalé
 *   automatiquement (le bureau peut corriger la date de fin avec un motif : CorrectSubscriptionEnd).
 * - Reprise (en_pause → actif).
 * - Résiliation (actif, en pause ou expiré → resilie).
 * - Classer sans suite (à payer → sans_suite) : l'inscrit sort de « Nouveaux inscrits à encaisser » et du « (N) ».
 * Pause : la confirmation liste les collectes prévues de l'abonnement ; « Annuler ces collectes (passages
 * rendus) » est coché par défaut et peut être décoché. Dans les deux cas, c'est journalisé.
 *
 * Verrous (règle commune) : 1) l'abonnement, 2) ses collectes prévues (par id).
 */
class ChangeSubscriptionStatus
{
    public const ACTIONS = [
        'pause' => ['Mettre en pause', [SubscriptionStatus::Active], SubscriptionStatus::Paused, 'Abonnement mis en pause'],
        'reprise' => ['Reprendre', [SubscriptionStatus::Paused], SubscriptionStatus::Active, 'Abonnement repris'],
        'resilier' => ['Résilier', [SubscriptionStatus::Active, SubscriptionStatus::Paused, SubscriptionStatus::Expired], SubscriptionStatus::Cancelled, 'Abonnement résilié'],
        'sans_suite' => ['Classer sans suite', [SubscriptionStatus::Unpaid], SubscriptionStatus::NoFollowUp, 'Classé sans suite'],
    ];

    /** @return array<string, string> actions possibles pour ce statut : clé => libellé */
    public static function optionsFor(SubscriptionStatus $status): array
    {
        $out = [];
        foreach (self::ACTIONS as $key => [$label, $from]) {
            if (in_array($status, $from, true)) {
                $out[$key] = $label;
            }
        }

        return $out;
    }

    public function handle(Staff $staff, Subscription $subscription, string $action, string $reason, bool $cancelPlanned = false): Subscription
    {
        if (! isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['status' => 'Choisissez une action.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        [, $from, $to, $journal] = self::ACTIONS[$action];

        return DB::transaction(function () use ($staff, $subscription, $from, $to, $journal, $reason, $cancelPlanned) {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if (! in_array($subscription->status, $from, true)) {
                throw ValidationException::withMessages(['status' => 'Impossible depuis le statut « '.$subscription->status->label().' ».']);
            }

            $before = $subscription->status;
            $subscription->status = $to;
            match ($to) {
                SubscriptionStatus::Paused => $subscription->paused_at = now(),
                SubscriptionStatus::Active => $subscription->paused_at = null,
                SubscriptionStatus::Cancelled, SubscriptionStatus::NoFollowUp => $subscription->cancelled_at = now(),
                default => null,
            };
            $subscription->save();
            AuditLog::record($journal, $staff, $subscription, trim($reason), ['avant' => $before->value, 'après' => $to->value]);

            if ($to === SubscriptionStatus::Paused) {
                $planned = Cycle::where('subscription_id', $subscription->id)->where('step', CycleStep::Planned)->orderBy('id')->lockForUpdate()->get();
                if ($planned->isNotEmpty() && $cancelPlanned) {
                    foreach ($planned as $cycle) {
                        $cycle->update(['step' => CycleStep::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Abonnement mis en pause', 'passage_kept' => false]);
                        AuditLog::record('Collecte annulée', $staff, $cycle, 'Abonnement mis en pause (passage rendu)');
                    }
                } elseif ($planned->isNotEmpty()) {
                    AuditLog::record('Collectes conservées malgré la pause', $staff, $subscription, trim($reason), ['collectes' => $planned->pluck('reference')->all()]);
                }
            }

            return $subscription;
        });
    }
}
