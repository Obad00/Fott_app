<?php

namespace App\Http\Controllers\Office;

use App\Actions\ResolveIncident;
use App\Http\Controllers\Controller;
use App\Models\Incident;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** POST /coord/incident/{id}/resoudre */
class IncidentController extends Controller
{
    public function resolve(Request $request, Incident $incident, ResolveIncident $action): RedirectResponse
    {
        $request->validate(['resolution' => ['required', 'string', 'max:500'], 'choice' => ['nullable', 'string']], ['resolution.required' => 'Écrivez ce qui a été fait.']);
        $action->handle($request->user('staff'), $incident, $request->string('resolution')->toString(), $request->input('choice'));

        return back()->with('status', 'Problème résolu.');
    }
}
