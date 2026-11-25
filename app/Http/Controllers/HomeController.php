<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Quartier;
use App\Support\Settings;
use Illuminate\View\View;

/** Accueil public = inscription (formules, quartiers et numéros viennent de la base). */
class HomeController extends Controller
{
    public function __invoke(Settings $settings): View
    {
        $plans = Plan::onSale()->get();
        $contactPhones = $settings->get('contact_phones', []);

        return view('pages.home', [
            'plans' => $plans,
            'quartiers' => Quartier::served()->get(),
            'fromPrice' => $plans->min('monthly_price'),
            'annualDiscount' => $settings->int('annual_discount_pct'),
            'returnHours' => $settings->int('return_hours'),
            'contactPhones' => $contactPhones,
            'mainPhone' => $contactPhones[0] ?? null,
        ]);
    }
}
