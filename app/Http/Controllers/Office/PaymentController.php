<?php

namespace App\Http\Controllers\Office;

use App\Actions\RecordPayment;
use App\Actions\RenewSubscription;
use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /coord/client/{id}/paiement : enregistrer un paiement reçu.
 * Avec subscription_id : premier paiement d'un inscrit. Sans : renouvellement (formule|durée au choix).
 */
class PaymentController extends Controller
{
    public function store(Request $request, Client $client, RecordPayment $record, RenewSubscription $renew): RedirectResponse
    {
        $request->validate([
            'subscription_id' => ['nullable', 'integer'],
            'offer' => ['required_without:subscription_id', 'nullable', 'regex:/^\d+\|(mensuel|annuel)$/'],
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::accepted())],
            'reference' => ['nullable', 'string', 'max:80'],
        ], [
            'offer.*' => 'Choisissez la formule et la durée.',
            'amount.*' => 'Écrivez le montant reçu, en FCFA.',
            'method.*' => 'Choisissez le moyen de paiement.',
            'reference.max' => 'La référence est trop longue.',
        ]);

        $staff = $request->user('staff');
        $method = PaymentMethod::from($request->string('method')->toString());
        $ref = $request->string('reference')->trim()->toString() ?: null;

        if ($request->filled('subscription_id')) {
            $subscription = Subscription::where('client_id', $client->id)->findOrFail($request->integer('subscription_id'));
            $record->handle($staff, $subscription, $request->integer('amount'), $method, $ref);
        } else {
            [$planId, $periodicity] = explode('|', $request->string('offer')->toString());
            $renew->handle($staff, $client, Plan::findOrFail((int) $planId), Periodicity::from($periodicity), $request->integer('amount'), $method, $ref);
        }

        return redirect('/coord')->with('status', 'Paiement enregistré.');
    }
}
