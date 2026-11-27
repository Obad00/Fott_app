<?php

namespace Tests\Concerns;

use App\Actions\ActivateSubscription;
use App\Enums\Periodicity;
use App\Enums\SettingType;
use App\Models\Client;
use App\Models\Laundry;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Subscription;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;

/** Données de test : réglages de la maquette + clients avec abonnement. */
trait FottFixtures
{
    /** Mercredi 25 novembre 2026, 10 h à Dakar. Week-ends suivants : 28-29 nov., 5-6 déc. */
    protected function freezeWednesday(string $time = '10:00'): CarbonImmutable
    {
        $now = CarbonImmutable::parse('2026-11-25 '.$time, 'Africa/Dakar');
        $this->travelTo($now);

        return $now;
    }

    /**
     * Réglages de départ (SettingsSeeder, sans numéro ni blanchisserie) + valeurs de TEST :
     * numéros FOTT et Blanchisserie Teranga, comme dans la maquette.
     */
    protected function seedSettings(): void
    {
        $this->seed(SettingsSeeder::class);
        $settings = app(Settings::class);
        $settings->set('contact_phones', ['221781560156', '221784319595'], SettingType::List);
        $settings->set('contact_whatsapp', '221781560156', SettingType::String);
        $settings->set('payment_number', '221781560156', SettingType::String);
        Laundry::create(['name' => 'Blanchisserie Teranga', 'phone' => '770000009', 'address' => 'Route de Ouakam, Dakar', 'active' => true]);
    }

    protected function essential(): Plan
    {
        return Plan::where('name', 'FOTT Essential')->firstOrFail();
    }

    protected function unpaidClient(?Plan $plan = null, Periodicity $periodicity = Periodicity::Monthly, array $attrs = []): Client
    {
        $client = Client::factory()->create($attrs + ['quartier_id' => Quartier::where('name', 'Mermoz')->value('id')]);
        $sub = Subscription::freezeFrom($plan ?? $this->essential(), $periodicity);
        $sub->client_id = $client->id;
        $sub->save();

        return $client->fresh(); // relu en base : colonnes par défaut comprises (mode strict)
    }

    /** Client avec abonnement actif, commencé à $startsOn (aujourd'hui par défaut). */
    protected function activeClient(?string $startsOn = null, ?Plan $plan = null, Periodicity $periodicity = Periodicity::Monthly, array $attrs = []): Client
    {
        $client = $this->unpaidClient($plan, $periodicity, $attrs);
        app(ActivateSubscription::class)->handle(
            $client->subscriptions()->first(),
            null,
            $startsOn ? CarbonImmutable::parse($startsOn) : null,
        );

        return $client->fresh();
    }
}
