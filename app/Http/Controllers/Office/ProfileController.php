<?php

namespace App\Http\Controllers\Office;

use App\Actions\ChangeOwnPassword;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** /coord/profil : chaque personne du bureau change son nom et son mot de passe (téléphone et rôle : l'administrateur, dans Équipe). */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('office.profile', ['staff' => $request->user('staff')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Écrivez votre prénom et votre nom.']);
        $staff = $request->user('staff');
        $name = trim($request->string('name')->toString());

        if ($name !== $staff->name) {
            $before = $staff->name;
            $staff->name = $name;
            $staff->save();
            AuditLog::record('Profil bureau modifié', $staff, $staff, null, ['avant' => ['nom' => $before], 'après' => ['nom' => $name]]);
        }

        return redirect('/coord/profil')->with('status', 'C’est enregistré.');
    }

    public function password(Request $request, ChangeOwnPassword $action): RedirectResponse
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'max:200'], 'new_password' => ['required', 'string', 'max:200'], 'new_password_confirmation' => ['nullable', 'string', 'max:200']],
            ['current_password.required' => 'Écrivez votre mot de passe actuel.', 'new_password.required' => 'Écrivez le nouveau mot de passe.'],
        );
        $staff = $request->user('staff');
        $action->handle($staff, $request->string('current_password')->toString(), $request->string('new_password')->toString(), (string) $request->input('new_password_confirmation'));

        // Cette session reste valable, les autres sont déconnectées (middleware auth.session) :
        // l'empreinte en session doit être celle du nouveau mot de passe (voir SettingsController::teamUpdate).
        $request->session()->regenerate();
        Auth::guard('staff')->setUser($staff);
        $request->session()->put('password_hash_staff', Auth::guard('staff')->hashPasswordForCookie($staff->getAuthPassword()));

        return redirect('/coord/profil')->with('status', 'Mot de passe changé.');
    }
}
