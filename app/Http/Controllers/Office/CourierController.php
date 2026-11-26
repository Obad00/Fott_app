<?php

namespace App\Http\Controllers\Office;

use App\Actions\ManageCourier;
use App\Enums\CourierStatus;
use App\Enums\CycleStep;
use App\Enums\Transport;
use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Quartier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/livreurs — maquette bur_livreurs. V1 : le bureau ajoute et désactive les livreurs. */
class CourierController extends Controller
{
    public function index(): View
    {
        return view('office.couriers', [
            'couriers' => Courier::with('quartier')->withCount(['cycles as open_count' => fn ($q) => $q->whereIn('step', CycleStep::open())])
                ->orderByRaw('case when status = ? then 0 else 1 end', [CourierStatus::Active->value])->orderBy('name')->get(),
            'quartiers' => Quartier::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, ManageCourier $action): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:120'],
            'quartier_id' => ['nullable', 'integer'],
            'transport' => ['required', Rule::enum(Transport::class)],
        ], ['name.required' => 'Écrivez le prénom et le nom.', 'phone.required' => 'Écrivez un numéro valide, par exemple 77 123 45 67.', 'transport.*' => 'Choisissez le transport.']);
        $courier = $action->create($request->user('staff'), $request->string('name')->toString(), $request->string('phone')->toString(),
            $request->filled('quartier_id') ? $request->integer('quartier_id') : null, Transport::from($request->string('transport')->toString()));

        return back()->with('status', 'Livreur ajouté : '.$courier->name.'.');
    }

    public function status(Request $request, Courier $courier, ManageCourier $action): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in([CourierStatus::Active->value, CourierStatus::Disabled->value])], 'reason' => ['nullable', 'string', 'max:300']]);
        $action->setStatus($request->user('staff'), $courier, CourierStatus::from($request->string('status')->toString()), $request->input('reason'));

        return back()->with('status', $courier->status === CourierStatus::Disabled ? 'Livreur désactivé.' : 'Livreur réactivé.');
    }
}
