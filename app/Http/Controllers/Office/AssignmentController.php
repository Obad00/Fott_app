<?php

namespace App\Http\Controllers\Office;

use App\Actions\AssignCourier;
use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Cycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Attribution des livreurs : un passage (POST /coord/cycle/{id}/livreur) ou plusieurs (POST /coord/collectes/attribuer). */
class AssignmentController extends Controller
{
    public function one(Request $request, Cycle $cycle, AssignCourier $assign): RedirectResponse
    {
        $courier = $this->courier($request);
        $assign->handle($request->user('staff'), $cycle, $courier);

        return back()->with('status', 'Livreur attribué : '.$courier->name.'.');
    }

    public function many(Request $request, AssignCourier $assign): RedirectResponse
    {
        $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']], ['ids.*' => 'Aucune collecte à attribuer.']);
        $courier = $this->courier($request);

        $result = $assign->many($request->user('staff'), array_map('intval', $request->input('ids')), $courier);

        $n = count($result['assigned']);
        $message = $n.' collecte'.($n > 1 ? 's' : '').' attribuée'.($n > 1 ? 's' : '').' à '.$courier->name.'.';
        if ($result['skipped']) {
            $message .= ' Ignorées (déjà terminées) : '.implode(', ', $result['skipped']).'.';
        }

        return back()->with('status', $message);
    }

    private function courier(Request $request): Courier
    {
        $request->validate(['livreur_id' => ['required', 'integer', 'exists:couriers,id']], ['livreur_id.*' => 'Choisissez le livreur.']);

        return Courier::findOrFail($request->integer('livreur_id'));
    }
}
