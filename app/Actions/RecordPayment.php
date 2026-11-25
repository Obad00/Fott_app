<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Le bureau enregistre à la main un paiement d'abonnement reçu (Wave, Orange Money, espèces) :
 * paiement « recu », puis l'abonnement démarre.
 *
 * Premier paiement d'un nouvel inscrit. Le renouvellement d'un abonné : RenewSubscription.
 *
 * Verrous (règle commune, voir app/Actions/README.md) : 1) l'abonnement payé. Le paiement est créé ensuite.
 */
class RecordPayment
{
    /** Uniquement pour le test de concurrence (pause après les vérifications). Toujours null ailleurs. */
    public static ?\Closure $afterChecks = null;

    public function __construct(private ActivateSubscription $activate) {}

    public function handle(Staff $staff, Subscription $subscription, int $amount, PaymentMethod $method, ?string $transactionRef = null): Payment
    {
        return DB::transaction(function () use ($staff, $subscription, $amount, $method, $transactionRef) {
            // Verrou sur l'abonnement, puis vérifications : un double clic sur « Reçu » ne crée qu'un paiement.
            $subscription = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if ($subscription->status !== SubscriptionStatus::Unpaid) {
                throw ValidationException::withMessages(['amount' => 'Cet abonnement n’est pas en attente de paiement.']);
            }
            if ($amount !== $subscription->price) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être de '.Money::fcfa($subscription->price).'.']);
            }
            if (self::$afterChecks) {
                (self::$afterChecks)();
            }

            $payment = Payment::create([
                'client_id' => $subscription->client_id,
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

            $this->activate->handle($subscription, $staff);

            return $payment;
        });
    }
}
