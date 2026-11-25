<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** POST /deconnexion : « Se déconnecter de ce téléphone » (client) ou « Sortir » (bureau). */
class LogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $wasStaff = Auth::guard('staff')->check();

        Auth::guard('client')->logout();
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($wasStaff ? '/bureau' : '/');
    }
}
