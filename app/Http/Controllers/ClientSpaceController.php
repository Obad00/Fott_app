<?php

namespace App\Http\Controllers;

use App\Actions\ReportIncident;
use App\Actions\UpdateClientInfo;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\SubscriptionStatus;
use App\Http\Requests\ClientInfoRequest;
use App\Models\Client;
use App\Models\Quartier;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** /client : l'écran change selon l'état (à payer, abonné, collecte prévue, suivi du linge). */
class ClientSpaceController extends Controller
{
    public function show(Request $request, Settings $settings): View
    {
        /** @var Client $client */
        $client = $request->user('client');
        $client->load('quartier');
        $subscription = $client->displaySubscription()?->load('plan');

        $cycles = $client->cycles()->with('subscription')->latest('pickup_date')->latest('id')->limit(10)->get();
        $open = $cycles->filter(fn ($c) => $c->step->isOpen())->sortBy('pickup_date')->values();
        $lastDelivered = $open->isEmpty() ? $cycles->first(fn ($c) => $c->step === CycleStep::Delivered) : null;

        $period = $subscription?->periodAt();

        // « Paiement reçu : votre abonnement est actif ! » une seule fois, juste après l'activation (maquette cli_abonnee).
        if ($subscription?->status === SubscriptionStatus::Active && $subscription->starts_on?->gte(today()->subDay())
            && ! $request->session()->has('welcomed_'.$subscription->id)) {
            $request->session()->put('welcomed_'.$subscription->id, true);
            if (! $request->session()->has('status')) {
                $request->session()->now('status', 'Paiement reçu : votre abonnement est actif !');
            }
        }

        return view('client.space', [
            'client' => $client,
            'subscription' => $subscription,
            'openCycles' => $open,
            'lastDelivered' => $lastDelivered,
            'canRequest' => $client->activeSubscriptions()->exists()
                && ! $open->contains(fn ($c) => $c->step === CycleStep::Planned),
            'paidUntil' => $client->paidUntil(),
            'overdue' => $client->payments()->with('cycle')
                ->where('type', PaymentType::Overage)->where('status', PaymentStatus::Due)->orderBy('id')->get(),
            'period' => $period,
            'usage' => $period ? $subscription->usageIn($period) : null,
            'quartiers' => Quartier::served()->get(),
            'contactPhone' => $settings->get('contact_phones', [])[0] ?? null,
            'whatsapp' => $settings->get('contact_whatsapp'),
            'liveVersion' => $client->liveFingerprint(),
        ]);
    }

    /** Route JSON de mise à jour automatique : seulement une empreinte de l'état. */
    public function state(Request $request): JsonResponse
    {
        return response()
            ->json(['v' => $request->user('client')->liveFingerprint()])
            ->header('Cache-Control', 'no-store');
    }

    public function updateInfo(ClientInfoRequest $request, UpdateClientInfo $action): RedirectResponse
    {
        $action->handle(
            $request->user('client'),
            $request->string('name')->toString(),
            $request->string('quartier')->toString(),
            $request->string('address')->toString(),
            $request->filled('lat') ? (float) $request->input('lat') : null,
            $request->filled('lng') ? (float) $request->input('lng') : null,
        );

        return redirect('/client#infos')->with('status', 'C’est enregistré.');
    }

    public function reportIncident(Request $request, ReportIncident $action): RedirectResponse
    {
        $request->validate(
            ['category' => ['required', Rule::in(array_map(fn ($c) => $c->value, ReportIncident::CLIENT_CATEGORIES))]],
            ['category.*' => 'Choisissez le type de problème.'],
        );

        $action->handle($request->user('client'), IncidentCategory::from($request->string('category')->toString()));

        return redirect('/client')->with('status', 'Problème envoyé. FOTT vous appelle.');
    }
}
