<?php

namespace App\Http\Controllers\Office;

use App\Actions\ChangeSubscriptionStatus;
use App\Actions\CorrectSubscriptionEnd;
use App\Actions\SetClientPassword;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\LoginCode;
use App\Models\Partner;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /coord/clients et /coord/client/{id} — maquettes bur_clients et bur_fiche. */
class ClientController extends Controller
{
    public const VIEWS = ['abonnes' => 'Abonnés', 'impaye' => 'Pas encore payé', 'tous' => 'Tous'];

    public function index(Request $request): View
    {
        $request->validate(['vue' => ['nullable', Rule::in(array_keys(self::VIEWS))], 'q' => ['nullable', 'string', 'max:80'], 'partenaire' => ['nullable', 'integer']]);
        $partner = $request->filled('partenaire') ? Partner::find($request->integer('partenaire')) : null;
        $view = $request->input('vue', 'abonnes');
        $q = trim((string) $request->input('q'));

        $clients = Client::with(['quartier', 'partner', 'subscriptions.plan'])
            ->when($partner, fn ($query) => $query->where('partner_id', $partner->id))
            ->when($view === 'abonnes', fn ($query) => $query->whereHas('subscriptions', fn ($s) => $s->where('status', SubscriptionStatus::Active)))
            ->when($view === 'impaye', fn ($query) => $query->whereHas('subscriptions', fn ($s) => $s->where('status', SubscriptionStatus::Unpaid)))
            ->when($q !== '', function ($query) use ($q) {
                $digits = preg_replace('/\D+/', '', $q);
                $query->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')
                    ->orWhereHas('quartier', fn ($z) => $z->where('name', 'like', '%'.$q.'%'))
                    ->orWhereHas('partner', fn ($z) => $z->where('code', Partner::normalizeCode($q)))
                    ->when(strlen($digits) >= 3, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%')));
            })
            ->orderBy('name')
            ->limit(500)
            ->get();

        return view('office.clients', ['clients' => $clients, 'view' => $view, 'q' => $q, 'partner' => $partner]);
    }

    public function show(Client $client): View
    {
        $client->load(['quartier', 'partner', 'subscriptions' => fn ($q) => $q->with('plan')->orderByDesc('id'), 'payments' => fn ($q) => $q->orderByDesc('id'), 'cycles' => fn ($q) => $q->orderByDesc('pickup_date')->orderByDesc('id')]);

        $subjects = [['client', [$client->id]], ['subscription', $client->subscriptions->pluck('id')], ['payment', $client->payments->pluck('id')], ['cycle', $client->cycles->pluck('id')]];
        $logs = AuditLog::query()
            ->where(function ($q) use ($subjects) {
                foreach ($subjects as [$type, $ids]) {
                    $q->orWhere(fn ($w) => $w->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')->limit(60)->get();

        $code = LoginCode::latestUsableFor($client->phone);

        return view('office.client', [
            'client' => $client,
            'logs' => $logs,
            'loginCode' => $code,
            'unpaid' => $client->subscriptions->firstWhere('status', SubscriptionStatus::Unpaid),
            'canRenew' => ! $client->subscriptions->contains(fn ($s) => $s->status === SubscriptionStatus::Unpaid)
                && ! $client->subscriptions->contains(fn ($s) => $s->status === SubscriptionStatus::Active && $s->starts_on?->isFuture()),
            'renewOffers' => TodayController::renewOffers(),
            'methods' => PaymentMethod::accepted(),
        ]);
    }

    /** POST /coord/client/{id}/mot-de-passe : nouveau mot de passe du client (oubli). */
    public function password(Request $request, Client $client, SetClientPassword $action): RedirectResponse
    {
        $request->validate(['client_password' => ['required', 'string', 'max:200']], ['client_password.required' => 'Écrivez le nouveau mot de passe.']);
        $action->handle($request->user('staff'), $client, $request->string('client_password')->toString());

        return back()->with('status', 'Mot de passe changé. Donnez-le au client par téléphone.');
    }

    /** POST /coord/abonnement/{id}/statut : pause, reprise, résiliation, classer sans suite. */
    public function changeStatus(Request $request, Subscription $subscription, ChangeSubscriptionStatus $action): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in(array_keys(ChangeSubscriptionStatus::ACTIONS))], 'reason' => ['required', 'string', 'max:300']],
            ['status.*' => 'Choisissez une action.', 'reason.required' => 'Le motif est obligatoire.']);
        $action->handle($request->user('staff'), $subscription, $request->string('status')->toString(), $request->string('reason')->toString(), $request->boolean('cancel_planned'));

        return back()->with('status', 'C’est enregistré.');
    }

    /** POST /coord/abonnement/{id}/fin : corriger « payé jusqu'au ». */
    public function correctEnd(Request $request, Subscription $subscription, CorrectSubscriptionEnd $action): RedirectResponse
    {
        $request->validate(['ends_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:300']],
            ['ends_on.*' => 'Choisissez la date de fin.', 'reason.required' => 'Le motif est obligatoire.']);
        $action->handle($request->user('staff'), $subscription, CarbonImmutable::createFromFormat('!Y-m-d', $request->string('ends_on')->toString()), $request->string('reason')->toString());

        return back()->with('status', 'Date de fin corrigée.');
    }
}
