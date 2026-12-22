<?php

namespace App\Http\Controllers\Office;

use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Plan;
use App\Support\OfficeToday;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/** /coord : « Aujourd'hui ». Maquette : bur_auj_1, bur_auj_recu, bur_auj_2, bur_auj_4. */
class TodayController extends Controller
{
    public function show(OfficeToday $today): View
    {
        $data = $today->all();

        return view('office.today', $data + [
            'couriers' => Courier::active()->orderBy('name')->get(),
            'renewOffers' => self::renewOffers(),
            'methods' => PaymentMethod::accepted(),
            'liveVersion' => $today->fingerprint($data),
            'missingSetup' => auth('staff')->user()->can('manage-settings') ? $today->missingSetup() : [],
        ]);
    }

    /** Mise à jour automatique : empreinte + nombre de choses à faire. Jamais de donnée personnelle ni de code. */
    public function state(OfficeToday $today): JsonResponse
    {
        $data = $today->all();

        return response()
            ->json(['v' => $today->fingerprint($data), 'n' => $data['todo']])
            ->header('Cache-Control', 'no-store');
    }

    /** Formules et durées proposées au renouvellement : « id|periodicite » => libellé avec prix. */
    public static function renewOffers(): array
    {
        $offers = [];
        foreach (Plan::onSale()->get() as $plan) {
            foreach (Periodicity::cases() as $p) {
                $offers[$plan->id.'|'.$p->value] = $plan->name.' · '.mb_strtolower($p->label()).' · '.money($plan->priceFor($p)).' F';
            }
        }

        return $offers;
    }
}
