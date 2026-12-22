<?php

namespace App\Http\Controllers;

use App\Actions\AuthenticateClient;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Connexion client (téléphone + mot de passe) et page de paiement.
 *
 * Après l'inscription, ou à la connexion d'un client qui n'a pas encore payé, le client est gardé en
 * session (« pay_client_id ») et voit la page /paiement : montant et lien marchand Wave. Il pourra entrer
 * dans son espace dès que le bureau aura enregistré le paiement.
 */
class ClientAuthController extends Controller
{
    public const PENDING = 'pay_client_id';

    public function show(Request $request, Settings $settings): View
    {
        return view('pages.login', ['mainPhone' => $settings->get('contact_phones', [])[0] ?? null]);
    }

    public function login(Request $request, AuthenticateClient $action): RedirectResponse
    {
        $request->validate(
            ['phone' => ['required', 'string', 'max:120'], 'password' => ['required', 'string', 'max:200']],
            ['phone.required' => 'Écrivez votre téléphone.', 'password.required' => 'Écrivez votre mot de passe.'],
        );

        $client = $action->handle($request->string('phone')->toString(), $request->string('password')->toString(), $request->ip());

        $request->session()->regenerate();
        if (! $client->hasPaid()) {
            $request->session()->put(self::PENDING, $client->id);

            return redirect('/paiement');
        }

        $request->session()->forget(self::PENDING);
        Auth::guard('client')->login($client, remember: true);

        return redirect('/client');
    }

    public function payment(Request $request, Settings $settings): View|RedirectResponse
    {
        $client = Client::find($request->session()->get(self::PENDING));
        if (! $client) {
            return redirect('/connexion');
        }
        if ($client->hasPaid()) {
            $request->session()->forget(self::PENDING);

            return redirect('/connexion')->with('status', 'Votre paiement est bien reçu. Connectez-vous.');
        }

        return view('pages.payment', [
            'client' => $client,
            'subscription' => $client->subscriptions()->with('plan')->where('status', SubscriptionStatus::Unpaid)->latest('id')->first(),
            'waveUrl' => config('fott.wave_payment_url'),
            'paymentNumber' => $settings->get('payment_number'),
            'mainPhone' => $settings->get('contact_phones', [])[0] ?? null,
        ]);
    }
}
