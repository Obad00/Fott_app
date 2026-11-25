<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte bureau désactivé est déconnecté à sa requête suivante. */
class EnsureActiveStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = Auth::guard('staff')->user();
        if ($staff && ! $staff->active) {
            Auth::guard('staff')->logout();
            $request->session()->regenerateToken();

            return redirect('/bureau')->withErrors(['phone' => 'Ce compte est désactivé. Voyez avec l’administrateur.']);
        }

        return $next($request);
    }
}
