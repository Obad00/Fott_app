<?php

namespace App\Http\Controllers\Office;

use App\Actions\AdvanceCycleStep;
use App\Enums\CycleStep;
use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Laundry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/suivi?etape=… — maquette bur_suivi. Ajouts V1 : « Peser », « Étape suivante » (une ligne ou la sélection). */
class TrackingController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['etape' => ['nullable', Rule::enum(CycleStep::class)]]);
        $step = $request->filled('etape') ? CycleStep::from($request->string('etape')->toString()) : null;

        $query = Cycle::with(['client.quartier', 'courier'])
            ->when($step, fn ($q) => $q->where('step', $step), fn ($q) => $q->whereIn('step', CycleStep::open()));
        $cycles = in_array($step, [CycleStep::Delivered, CycleStep::Cancelled], true)
            ? $query->orderByDesc('pickup_date')->orderByDesc('id')->limit(200)->get()
            : $query->orderBy('pickup_date')->orderBy('slot')->orderBy('id')->get();

        return view('office.tracking', [
            'cycles' => $cycles,
            'step' => $step,
            'couriers' => Courier::active()->orderBy('name')->get(),
            'laundries' => Laundry::active()->orderBy('name')->get(),
        ]);
    }

    /** POST /coord/suivi/etape : « Étape suivante » pour la sélection. Les passages refusés sont ignorés et listés. */
    public function advanceMany(Request $request, AdvanceCycleStep $advance): RedirectResponse
    {
        $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => [Rule::enum(CycleStep::class)],
            'laundry_id' => ['nullable', 'integer', 'exists:laundries,id'],
        ], ['items.required' => 'Cochez au moins un linge.', 'items.*' => 'Sélection invalide.']);

        $items = [];
        foreach ($request->input('items') as $id => $step) {
            $items[(int) $id] = CycleStep::from($step);
        }
        $laundry = $request->filled('laundry_id') ? Laundry::find($request->integer('laundry_id')) : null;
        $result = $advance->many($request->user('staff'), $items, $laundry);

        $n = count($result['advanced']);
        $message = $n.' linge'.($n > 1 ? 's' : '').' passé'.($n > 1 ? 's' : '').' à l’étape suivante.';
        if ($result['skipped']) {
            $message .= ' Ignorés : '.implode(' ', $result['skipped']);
        }

        return back()->with('status', $message);
    }
}
