<?php

namespace App\Actions;

use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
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
 * - Classer sans suite (à payer → resilie) : l'inscrit sort de « Nouveaux inscrits à encaisser » et du « (N) ».
 * Les collectes déjà prévues ne sont pas annulées automatiquement : le bureau décide (Suivi).
 *
 * Verrous (règle commune) : 1) l'abonnement.
 */
class ChangeSubscriptionStatus
{
    public const ACTIONS = [
        'pause' => ['Mettre en pause', [SubscriptionStatus::Active], SubscriptionStatus::Paused, 'Abonnement mis en pause'],
        'reprise' => ['Reprendre', [SubscriptionStatus::Paused], SubscriptionStatus::Active, 'Abonnement repris'],
        'resilier' => ['Résilier', [SubscriptionStatus::Active, SubscriptionStatus::Paused, SubscriptionStatus::Expired], SubscriptionStatus::Cancelled, 'Abonnement résilié'],
        'sans_suite' => ['Classer sans suite', [SubscriptionStatus::Unpaid], SubscriptionStatus::Cancelled, 'Classé sans suite'],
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

    public function handle(Staff $staff, Subscription $subscription, string $action, string $reason): Subscription
    {
        if (! isset(self::ACTIONS[$action])) {
            throw ValidationException::withMessages(['status' => 'Choisissez une action.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        [, $from, $to, $journal] = self::ACTIONS[$action];

        return DB::transaction(function () use ($staff, $subscription, $from, $to, $journal, $reason) {
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if (! in_array($subscription->status, $from, true)) {
                throw ValidationException::withMessages(['status' => 'Impossible depuis le statut « '.$subscription->status->label().' ».']);
            }

            $before = $subscription->status;
            $subscription->status = $to;
            match ($to) {
                SubscriptionStatus::Paused => $subscription->paused_at = now(),
                SubscriptionStatus::Active => $subscription->paused_at = null,
                SubscriptionStatus::Cancelled => $subscription->cancelled_at = now(),
                default => null,
            };
            $subscription->save();
            AuditLog::record($journal, $staff, $subscription, trim($reason), ['avant' => $before->value, 'après' => $to->value]);

            return $subscription;
        });
    }
}
