<?php

namespace App\Actions;

use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** Démarre un abonnement payé : début aujourd'hui, « payé jusqu'au » calculé, statut actif. */
class ActivateSubscription
{
    public function handle(Subscription $subscription, ?Staff $actor = null, ?CarbonInterface $startsOn = null): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Unpaid) {
            throw ValidationException::withMessages(['subscription' => 'Cet abonnement n’est pas en attente de paiement.']);
        }

        $start = ($startsOn ?? now())->toImmutable()->startOfDay();
        $subscription->update([
            'starts_on' => $start,
            'ends_on' => Subscription::endsOnFor($start, $subscription->periodicity),
            'status' => SubscriptionStatus::Active,
        ]);

        AuditLog::record('Abonnement activé', $actor, $subscription, 'Paiement reçu');

        return $subscription;
    }
}
