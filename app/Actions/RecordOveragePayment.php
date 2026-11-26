<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Staff;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Encaisser un dépassement « a_payer » (montant, moyen, référence) : il passe à « recu ».
 *
 * Verrous (règle commune) : 4) le paiement. Un double clic ne l'encaisse qu'une fois.
 */
class RecordOveragePayment
{
    public function handle(Staff $staff, Payment $payment, int $amount, PaymentMethod $method, ?string $transactionRef = null): Payment
    {
        return DB::transaction(function () use ($staff, $payment, $amount, $method, $transactionRef) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->type !== PaymentType::Overage || $payment->status !== PaymentStatus::Due) {
                throw ValidationException::withMessages(['amount' => 'Ce dépassement n’est pas à encaisser.']);
            }
            if ($amount !== $payment->amount) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être de '.Money::fcfa($payment->amount).'.']);
            }

            $payment->update([
                'status' => PaymentStatus::Received,
                'method' => $method,
                'transaction_ref' => $transactionRef ?: null,
                'verified_by' => $staff->id,
                'verified_at' => now(),
                'paid_at' => now(),
            ]);
            AuditLog::record('Dépassement encaissé', $staff, $payment, 'Vérifié par le bureau');

            return $payment;
        });
    }
}
