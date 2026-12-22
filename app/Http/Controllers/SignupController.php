<?php

namespace App\Http\Controllers;

use App\Actions\RegisterClient;
use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Http\Requests\SignupRequest;
use Illuminate\Http\RedirectResponse;

/** POST /abonnement : inscription, puis page de paiement (connexion possible une fois l'abonnement payé). */
class SignupController extends Controller
{
    public function __invoke(SignupRequest $request, RegisterClient $register): RedirectResponse
    {
        $client = $register->handle(
            name: $request->string('name')->toString(),
            phone: $request->string('phone')->toString(),
            quartier: $request->string('quartier')->toString(),
            address: $request->string('address')->toString(),
            lat: $request->filled('lat') ? (float) $request->input('lat') : null,
            lng: $request->filled('lng') ? (float) $request->input('lng') : null,
            planId: $request->integer('plan_id'),
            periodicity: Periodicity::from($request->string('periodicity')->toString()),
            preferredMethod: PaymentMethod::Wave, // seul moyen proposé
            password: $request->string('password')->toString(),
            partnerCode: $request->string('partner_code')->toString(),
        );

        $request->session()->regenerate();
        $request->session()->put(ClientAuthController::PENDING, $client->id);

        return redirect('/paiement');
    }
}
