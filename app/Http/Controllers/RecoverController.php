<?php

namespace App\Http\Controllers;

use App\Actions\RequestLoginCode;
use App\Actions\VerifyLoginCode;
use App\Http\Requests\SignupRequest;
use App\Support\Phone;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** « Retrouver mon espace » : numéro → code à 6 chiffres → espace client. */
class RecoverController extends Controller
{
    public function show(Request $request, Settings $settings): View
    {
        if ($request->boolean('changer')) {
            $request->session()->forget('recover_phone');
        }

        return view('pages.recover', [
            'phone' => $request->session()->get('recover_phone'),
            'mainPhone' => $settings->get('contact_phones', [])[0] ?? null,
        ]);
    }

    public function requestCode(Request $request, RequestLoginCode $action): RedirectResponse
    {
        $request->validate(
            ['phone' => ['required', 'string', 'max:120', SignupRequest::phoneRule()]],
            ['phone.required' => 'Écrivez un numéro valide, par exemple 77 123 45 67.'],
        );

        $action->handle($request->string('phone')->toString(), $request->ip());
        $request->session()->put('recover_phone', Phone::normalize($request->string('phone')->toString()));

        return redirect('/retrouver');
    }

    public function verify(Request $request, VerifyLoginCode $action): RedirectResponse
    {
        $request->validate(
            ['phone' => ['required', 'string', 'max:120'], 'code' => ['required', 'digits:6']],
            ['code.required' => 'Écrivez le code à 6 chiffres.', 'code.digits' => 'Le code a 6 chiffres.'],
        );

        $client = $action->handle($request->string('phone')->toString(), $request->string('code')->toString(), $request->ip());

        Auth::guard('client')->login($client, remember: true);
        $request->session()->regenerate();
        $request->session()->forget('recover_phone');

        return redirect('/client');
    }
}
