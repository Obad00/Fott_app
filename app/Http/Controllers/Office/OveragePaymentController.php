<?php

namespace App\Http\Controllers\Office;

use App\Actions\RecordOveragePayment;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /coord/paiement/{id}/recu : encaisser un dépassement. */
class OveragePaymentController extends Controller
{
    public function store(Request $request, Payment $payment, RecordOveragePayment $action): RedirectResponse
    {
        $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::accepted())],
            'reference' => ['nullable', 'string', 'max:80'],
        ], ['amount.*' => 'Écrivez le montant reçu, en FCFA.', 'method.*' => 'Choisissez le moyen de paiement.']);
        $action->handle($request->user('staff'), $payment, $request->integer('amount'), PaymentMethod::from($request->string('method')->toString()), $request->string('reference')->trim()->toString() ?: null);

        return back()->with('status', 'Paiement enregistré.');
    }
}
