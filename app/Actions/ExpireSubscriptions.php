<?php

namespace App\Actions;

use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Subscription;

/** Tâche planifiée (chaque nuit) : un abonnement actif dont la date « payé jusqu'au » est passée devient « expire ». */
class ExpireSubscriptions
{
    public function handle(): int
    {
        $count = 0;
        Subscription::where('status', SubscriptionStatus::Active)
            ->where('ends_on', '<', today()->toDateString())
            ->lazyById()
            ->each(function (Subscription $subscription) use (&$count) {
                $subscription->update(['status' => SubscriptionStatus::Expired]);
                AuditLog::record('Abonnement expiré', null, $subscription, 'Date « payé jusqu’au » passée');
                $count++;
            });

        return $count;
    }
}
