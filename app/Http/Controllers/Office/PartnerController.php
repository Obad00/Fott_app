<?php

namespace App\Http\Controllers\Office;

use App\Actions\ManageSettings;
use App\Http\Controllers\Controller;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /coord/partenaires — partenaires apporteurs de clients. Administrateur seulement (manage-settings, sur la route). */
class PartnerController extends Controller
{
    public function index(): View
    {
        return view('office.partners', [
            'partners' => Partner::withCount('clients')->orderByDesc('active')->orderBy('name')->get(),
        ]);
    }

    /** Ajout (code généré automatiquement) ou modification (nom, téléphone, actif ; le code ne change pas). */
    public function save(Request $request, ManageSettings $action, ?Partner $partner = null): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30']],
            ['name.required' => 'Écrivez le nom du partenaire.']);
        $saved = $action->savePartner($request->user('staff'), $partner, [
            'name' => $request->string('name')->toString(),
            'phone' => $request->input('phone'),
            'active' => $partner ? $request->boolean('active') : true,
        ]);

        return back()->with('status', $partner ? 'Partenaire enregistré.' : 'Partenaire ajouté. Son code : '.$saved->code.'.');
    }
}
