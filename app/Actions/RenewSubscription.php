<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Dates;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renouvellement payé : nouvel abonnement (formule et durée au choix, prix figé) + paiement « recu ».
 * - Abonné encore actif : le nouvel abonnement démarre le LENDEMAIN de « payé jusqu'au ».
 * - Abonnement déjà terminé : il démarre le jour du paiement.
 *
 * Verrous (règle commune, voir app/Actions/README.md) : 1) tous les abonnements du client, par id.
 */
class RenewSubscription
{
    public function handle(Staff $staff, Client $client, Plan $plan, Periodicity $periodicity, int $amount, PaymentMethod $method, ?string $transactionRef = null): Subscription
    {
        return DB::transaction(function () use ($staff, $client, $plan, $periodicity, $amount, $method, $transactionRef) {
            // Verrou 1) : les abonnements du client, par id. Pas de double renouvellement.
            $subs = Subscription::where('client_id', $client->id)->orderBy('id')->lockForUpdate()->get();
            $today = CarbonImmutable::today();

            if ($subs->contains(fn ($s) => $s->status === SubscriptionStatus::Unpaid)) {
                throw ValidationException::withMessages(['amount' => 'Ce client a un abonnement à payer : encaissez-le d’abord.']);
            }
            $active = $subs->filter(fn ($s) => $s->status === SubscriptionStatus::Active);
            if ($active->contains(fn ($s) => $s->starts_on->gt($today))) {
                throw ValidationException::withMessages(['amount' => 'Cet abonnement est déjà renouvelé jusqu’au '.Dates::long($active->max('ends_on')).'.']);
            }
            if (! $plan->on_sale) {
                throw ValidationException::withMessages(['plan' => 'Cette formule n’est plus en vente.']);
            }
            $price = $plan->priceFor($periodicity);
            if ($amount !== $price) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être de '.Money::fcfa($price).' pour '.$plan->name.' ('.mb_strtolower($periodicity->label()).').']);
            }

            $current = $active->filter(fn ($s) => $s->ends_on->gte($today))->sortBy('ends_on')->last();
            $start = $current ? CarbonImmutable::parse($current->ends_on->toDateString())->addDay() : $today;

            $subscription = Subscription::freezeFrom($plan, $periodicity);
            $subscription->fill([
                'client_id' => $client->id,
                'preferred_method' => $method,
                'starts_on' => $start,
                'ends_on' => Subscription::endsOnFor($start, $periodicity),
                'status' => SubscriptionStatus::Active,
            ])->save();

            $payment = Payment::create([
                'client_id' => $client->id,
                'subscription_id' => $subscription->id,
                'type' => PaymentType::Subscription,
                'amount' => $amount,
                'method' => $method,
                'transaction_ref' => $transactionRef ?: null,
                'status' => PaymentStatus::Received,
                'verified_by' => $staff->id,
                'verified_at' => now(),
                'paid_at' => now(),
            ]);
            AuditLog::record('Paiement reçu', $staff, $payment, 'Vérifié par le bureau');
            AuditLog::record('Abonnement renouvelé', $staff, $subscription, $current ? 'Suite de '.$current->reference : 'Après la fin du précédent', [
                'début' => $subscription->starts_on->toDateString(),
                'fin' => $subscription->ends_on->toDateString(),
            ]);

            return $subscription;
        });
    }
}
