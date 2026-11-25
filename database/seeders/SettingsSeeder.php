<?php

namespace Database\Seeders;

use App\Enums\SettingType;
use App\Models\Laundry;
use App\Models\Plan;
use App\Models\Quartier;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Réglages de départ (valeurs de la maquette). Peut tourner en production pour l'installation :
 * il ne crée que ce qui manque et ne modifie pas ce que l'administrateur a déjà changé.
 */
class SettingsSeeder extends Seeder
{
    public function run(Settings $settings): void
    {
        $rules = [
            'overage_price_per_kg' => [SettingType::Integer, 1000, 'Kilo supplémentaire (FCFA)'],
            'slot_capacity' => [SettingType::Integer, 20, 'Collectes max. par créneau'],
            'annual_discount_pct' => [SettingType::Integer, 20, 'Réduction annuelle (%)'],
            'return_hours' => [SettingType::Integer, 48, 'Retour du linge (heures)'],
            'booking_weeks_ahead' => [SettingType::Integer, 2, 'Collectes proposées (semaines à l’avance)'],
            'booking_cutoff_hours' => [SettingType::Integer, 12, 'Délai minimum avant un créneau (heures)'],
            'payment_number' => [SettingType::String, '221781560156', 'Numéro Wave / Orange Money'],
            'contact_phones' => [SettingType::List, ['221781560156', '221784319595'], 'Téléphones FOTT'],
            'contact_whatsapp' => [SettingType::String, '221781560156', 'WhatsApp FOTT'],
        ];
        $existing = $settings->all();
        foreach ($rules as $key => [$type, $value, $label]) {
            if (! array_key_exists($key, $existing)) {
                $settings->set($key, $value, $type, $label);
            }
        }

        $plans = [
            ['FOTT Essential', 20, 2, 16000, 153600],
            ['FOTT Comfort', 60, 4, 48000, 460800],
            ['FOTT Privilege', 120, 4, 92000, 883200],
        ];
        foreach ($plans as $i => [$name, $kg, $cycles, $monthly, $annual]) {
            Plan::firstOrCreate(['name' => $name], [
                'quota_kg' => $kg,
                'cycles_included' => $cycles,
                'monthly_price' => $monthly,
                'annual_price' => $annual,
                'on_sale' => true,
                'sort_order' => $i + 1,
            ]);
        }

        foreach (['Almadies', 'Mamelles', 'Mermoz', 'Ngor', 'Ouakam', 'Yoff'] as $name) {
            Quartier::firstOrCreate(['name' => $name], ['served' => true]);
        }

        Laundry::firstOrCreate(['name' => 'Blanchisserie Teranga'], [
            'phone' => '770000009',
            'address' => 'Route de Ouakam, Dakar',
            'active' => true,
        ]);
    }
}
