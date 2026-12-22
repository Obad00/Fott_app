<?php

namespace App\Http\Controllers\Office;

use App\Actions\AdvanceCycleStep;
use App\Actions\ConfirmDeliveryByCall;
use App\Actions\CorrectCycleStep;
use App\Actions\CorrectWeight;
use App\Actions\RecordWeight;
use App\Enums\CallResult;
use App\Enums\CycleStep;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Laundry;
use App\Models\Payment;
use App\Support\Overage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/cycle/{id} — détail d'un passage (maquette bur_passage) et ses commandes. */
class CycleController extends Controller
{
    public function show(Cycle $cycle, Overage $overage): View
    {
        $cycle->load(['client.quartier', 'subscription.plan', 'courier', 'laundry']);
        $payments = Payment::where('cycle_id', $cycle->id)->where('type', PaymentType::Overage)->orderBy('id')->get();
        $incidents = Incident::where('cycle_id', $cycle->id)->orderBy('id')->get();

        $logs = AuditLog::query()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', 'cycle')->where('subject_id', $cycle->id))
                ->orWhere(fn ($q) => $q->where('subject_type', 'payment')->whereIn('subject_id', $payments->pluck('id')))
                ->orWhere(fn ($q) => $q->where('subject_type', 'incident')->whereIn('subject_id', $incidents->pluck('id'))))
            ->orderBy('created_at')->orderBy('id')->get();

        return view('office.cycle', [
            'cycle' => $cycle,
            'payments' => $payments,
            'incidents' => $incidents,
            'logs' => $logs,
            'gap' => Overage::gap($cycle, $payments),
            'remaining' => $cycle->step === CycleStep::Planned ? $overage->remainingKg($cycle->subscription, $cycle) : null,
            'couriers' => Courier::active()->orderBy('name')->get(),
            'laundries' => Laundry::active()->orderBy('name')->get(),
            'methods' => PaymentMethod::accepted(),
        ]);
    }

    /** POST /coord/cycle/{id}/pesee : première pesée → « récupéré ». */
    public function weigh(Request $request, Cycle $cycle, RecordWeight $action): RedirectResponse
    {
        $this->validateWeight($request);
        $action->handle($request->user('staff'), $cycle, $request->integer('weight'), self::accord($request));

        return back()->with('status', 'Pesée enregistrée : '.$cycle->reference.' est récupéré.');
    }

    /** POST /coord/cycle/{id}/poids : corriger le poids (motif obligatoire). */
    public function correctWeight(Request $request, Cycle $cycle, CorrectWeight $action): RedirectResponse
    {
        $this->validateWeight($request, withReason: true);
        $action->handle($request->user('staff'), $cycle, $request->integer('weight'), $request->string('reason')->toString(), self::accord($request));

        return back()->with('status', 'Poids corrigé.');
    }

    /** POST /coord/cycle/{id}/etape : « Étape suivante ». */
    public function advance(Request $request, Cycle $cycle, AdvanceCycleStep $action): RedirectResponse
    {
        $request->validate(['from' => ['required', Rule::enum(CycleStep::class)], 'laundry_id' => ['nullable', 'integer', 'exists:laundries,id']]);
        $laundry = $request->filled('laundry_id') ? Laundry::find($request->integer('laundry_id')) : null;
        $cycle = $action->handle($request->user('staff'), $cycle, CycleStep::from($request->string('from')->toString()), $laundry);

        return back()->with('status', $cycle->reference.' : '.mb_strtolower($cycle->step->label()).'.');
    }

    /** POST /coord/cycle/{id}/statut : changer l'étape à la main (motif obligatoire). */
    public function correctStep(Request $request, Cycle $cycle, CorrectCycleStep $action): RedirectResponse
    {
        $request->validate([
            'status' => ['required', Rule::enum(CycleStep::class)],
            'reason' => ['required', 'string', 'max:300'],
            'return_passage' => ['nullable', 'boolean'],
        ], ['status.*' => 'Choisissez l’étape.', 'reason.required' => 'Le motif est obligatoire.']);
        $action->handle($request->user('staff'), $cycle, CycleStep::from($request->string('status')->toString()), $request->string('reason')->toString(), $request->boolean('return_passage'));

        return back()->with('status', 'Étape corrigée.');
    }

    /** POST /coord/cycle/{id}/appel : confirmé, pas de réponse, il conteste. */
    public function call(Request $request, Cycle $cycle, ConfirmDeliveryByCall $action): RedirectResponse
    {
        $request->validate(['outcome' => ['required', Rule::enum(CallResult::class)], 'note' => ['nullable', 'string', 'max:300']], ['outcome.*' => 'Choisissez le résultat de l’appel.']);
        $result = CallResult::from($request->string('outcome')->toString());
        $action->handle($request->user('staff'), $cycle, $result, $request->string('note')->toString());

        return back()->with('status', match ($result) {
            CallResult::Confirmed => 'Livraison confirmée.',
            CallResult::NoAnswer => 'Appel noté. Rappelez plus tard.',
            CallResult::Disputed => 'Réclamation ouverte : elle apparaît dans « Problèmes signalés ».',
        });
    }

    private function validateWeight(Request $request, bool $withReason = false): void
    {
        $request->validate(array_filter([
            'weight' => ['required', 'integer', 'min:1', 'max:500'],
            'accord' => ['nullable', Rule::in(['oui', 'non'])],
            'reason' => $withReason ? ['required', 'string', 'max:300'] : null,
        ]), [
            'weight.*' => 'Écrivez le poids en kilos (nombre entier).',
            'reason.required' => 'Le motif est obligatoire.',
        ]);
    }

    private static function accord(Request $request): ?bool
    {
        return match ($request->input('accord')) {
            'oui' => true,
            'non' => false,
            default => null,
        };
    }
}
