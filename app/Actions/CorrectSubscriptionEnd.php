<?php

namespace App\Actions;

use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Dates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corriger la date « payé jusqu'au » (ex. après une pause). Motif obligatoire, journalisé.
 * Pas avant le début ; pas au-delà du début d'un abonnement suivant du même client (pas de chevauchement).
 *
 * Verrous (règle commune) : 1) tous les abonnements du client, par id.
 */
class CorrectSubscriptionEnd
{
    public function handle(Staff $staff, Subscription $subscription, CarbonImmutable $endsOn, string $reason): Subscription
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }

        return DB::transaction(function () use ($staff, $subscription, $endsOn, $reason) {
            $subs = Subscription::where('client_id', $subscription->client_id)->orderBy('id')->lockForUpdate()->get();
            $subscription = $subs->firstWhere('id', $subscription->id);

            if (! $subscription->starts_on) {
                throw ValidationException::withMessages(['ends_on' => 'Cet abonnement n’a pas encore commencé.']);
            }
            if ($endsOn->lt($subscription->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => 'La fin ne peut pas être avant le début ('.Dates::short($subscription->starts_on).').']);
            }
            $next = $subs->filter(fn ($s) => $s->id !== $subscription->id && ! in_array($s->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::NoFollowUp], true)
                && $s->starts_on && $s->starts_on->gt($subscription->starts_on))->sortBy('starts_on')->first();
            if ($next && $endsOn->gte($next->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => 'La fin doit être avant le début de l’abonnement suivant ('.Dates::short($next->starts_on).').']);
            }

            $before = $subscription->ends_on->toDateString();
            $subscription->ends_on = $endsOn;
            if ($subscription->status === SubscriptionStatus::Expired && $endsOn->gte(CarbonImmutable::today())) {
                $subscription->status = SubscriptionStatus::Active;
            }
            $subscription->save();
            AuditLog::record('Date de fin corrigée', $staff, $subscription, trim($reason), ['avant' => $before, 'après' => $endsOn->toDateString()]);

            return $subscription;
        });
    }
}
