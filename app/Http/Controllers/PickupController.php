<?php

namespace App\Http\Controllers;

use App\Actions\CancelPickup;
use App\Actions\RequestPickup;
use App\Enums\Slot;
use App\Enums\SubscriptionStatus;
use App\Models\Cycle;
use App\Support\Dates;
use App\Support\PickupSlots;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** « Quand passer ? » : demander une collecte, l'annuler. */
class PickupController extends Controller
{
    public function create(Request $request, PickupSlots $slots, Settings $settings): View|RedirectResponse
    {
        $client = $request->user('client')->load(['quartier', 'currentSubscription']);
        $subscription = $client->currentSubscription;
        if ($subscription?->status !== SubscriptionStatus::Active) {
            return redirect('/client');
        }

        $days = $slots->offered($subscription);

        // Pourquoi aucun créneau : passages de la période épuisés, ou tout est complet / fermé.
        $noSlotReason = null;
        if (! $days) {
            $period = $subscription->periodAt();
            $noSlotReason = $period && $subscription->usageIn($period)['cycles'] >= $subscription->cycles_included
                ? 'Vous avez utilisé vos '.$subscription->cycles_included.' passages jusqu’au '.Dates::short($period->end).'.'
                : 'Aucun créneau libre pour le moment.';
        }

        return view('client.pickup', [
            'noSlotReason' => $noSlotReason,
            'client' => $client,
            'mainDays' => array_slice($days, 0, 4),
            'otherDays' => array_slice($days, 4),
            'contactPhone' => $settings->get('contact_phones', [])[0] ?? null,
        ]);
    }

    public function store(Request $request, RequestPickup $action): RedirectResponse
    {
        $request->validate(['when' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}\|(matin|apres_midi)$/']], [
            'when.*' => 'Choisissez un jour et un créneau.',
        ]);
        [$date, $slot] = explode('|', $request->string('when')->toString());
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, config('app.timezone'));
        } catch (\Throwable) {
            throw ValidationException::withMessages(['when' => 'Choisissez un jour et un créneau.']);
        }

        $cycle = $action->handle($request->user('client'), $day, Slot::from($slot));

        return redirect('/client')->with('status', 'C’est noté ! Nous passons '.Dates::long($cycle->pickup_date).', '.$cycle->slot->hours().'.');
    }

    public function cancel(Request $request, Cycle $cycle, CancelPickup $action): RedirectResponse
    {
        $action->handle($request->user('client'), $cycle);

        return redirect('/client')->with('status', 'Collecte annulée. Votre passage vous est rendu.');
    }
}
