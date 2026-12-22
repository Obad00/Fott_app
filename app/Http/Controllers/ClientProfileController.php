<?php

namespace App\Http\Controllers;

use App\Actions\ChangeOwnPassword;
use App\Models\Quartier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** /client/profil : mes infos (POST /client/infos) et mon mot de passe. */
class ClientProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('client.profile', [
            'client' => $request->user('client')->load('quartier'),
            'quartiers' => Quartier::served()->orderBy('name')->get(),
        ]);
    }

    public function password(Request $request, ChangeOwnPassword $action): RedirectResponse
    {
        $request->validate(
            ['current_password' => ['nullable', 'string', 'max:200'], 'new_password' => ['required', 'string', 'max:200'], 'new_password_confirmation' => ['nullable', 'string', 'max:200']],
            ['new_password.required' => 'Écrivez le nouveau mot de passe.'],
        );
        $client = $request->user('client');
        $action->handle($client, (string) $request->input('current_password'), $request->string('new_password')->toString(), (string) $request->input('new_password_confirmation'));

        // Ce téléphone reste connecté (nouveau jeton « se souvenir ») ; les autres appareils devront se reconnecter.
        Auth::guard('client')->login($client, remember: true);
        $request->session()->regenerate();

        return redirect('/client/profil')->with('status', 'Mot de passe changé.');
    }
}
