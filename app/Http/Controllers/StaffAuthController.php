<?php

namespace App\Http\Controllers;

use App\Actions\AuthenticateStaff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** /bureau : connexion du bureau (adresse jamais liée côté client). */
class StaffAuthController extends Controller
{
    public function show(): View
    {
        return view('office.login');
    }

    public function login(Request $request, AuthenticateStaff $action): RedirectResponse
    {
        $request->validate(
            ['phone' => ['required', 'string', 'max:120'], 'password' => ['required', 'string', 'max:200']],
            ['phone.required' => 'Écrivez votre téléphone.', 'password.required' => 'Écrivez votre mot de passe.'],
        );

        $staff = $action->handle($request->string('phone')->toString(), $request->string('password')->toString(), $request->ip());

        Auth::guard('staff')->login($staff);
        $request->session()->regenerate();

        return redirect()->intended('/coord');
    }
}
