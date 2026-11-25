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
 * Avancé du LOT 2 (sans écran) pour la démonstration du LOT 1. Le LOT 2 ajoutera l'écran
 * du bureau, le renouvellement et l'encaissement des dépassements.
 */
class RecordPayment
{
    public function __construct(private ActivateSubscription $activate) {}

    public function handle(Staff $staff, Subscription $subscription, int $amount, PaymentMethod $method, ?string $transactionRef = null): Payment
    {
        if ($subscription->status !== SubscriptionStatus::Unpaid) {
            throw ValidationException::withMessages(['amount' => 'Cet abonnement n’est pas en attente de paiement.']);
        }
        if ($amount !== $subscription->price) {
            throw ValidationException::withMessages(['amount' => 'Le montant doit être de '.Money::fcfa($subscription->price).'.']);
        }

        return DB::transaction(function () use ($staff, $subscription, $amount, $method, $transactionRef) {
            $payment = Payment::create([
                'client_id' => $subscription->client_id,
                'subscription_id' => $subscription->id,
                'type' => PaymentType::Subscription,
                'amount' => $amount,
                'method' => $method,
                'transaction_ref' => $transactionRef,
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
