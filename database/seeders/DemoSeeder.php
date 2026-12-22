<?php

namespace Database\Seeders;

use App\Enums\CourierStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Periodicity;
use App\Enums\SettingType;
use App\Enums\Slot;
use App\Enums\StaffRole;
use App\Enums\SubscriptionStatus;
use App\Enums\Transport;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Courier;
use App\Models\Cycle;
use App\Models\Laundry;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Staff;
use App\Models\Subscription;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Données de démonstration : personnes et numéros FICTIFS (770 00 00 xx). Jamais en production.
 * Mot de passe des comptes bureau et des clients de démo : DEMO_STAFF_PASSWORD dans .env.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder interdit en production.');
        }
        $password = config('fott.demo_staff_password');
        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException('DemoSeeder arrêté : DEMO_STAFF_PASSWORD est vide. Choisissez un mot de passe de test (10 caractères minimum) et mettez-le dans .env.');
        }
        if (mb_strlen($password) < 10) {
            throw new RuntimeException('DemoSeeder arrêté : DEMO_STAFF_PASSWORD fait moins de 10 caractères. Allongez-le dans .env.');
        }

        // Blanchisserie FICTIVE pour la démo locale (SettingsSeeder n'en crée aucune) ; numéros fictifs seulement s'ils manquent.
        $settings = app(Settings::class);
        if (! $settings->get('contact_phones')) {
            $settings->set('contact_phones', ['221770000090', '221770000091'], SettingType::List);
        }
        foreach (['contact_whatsapp', 'payment_number'] as $key) {
            if (! $settings->get($key)) {
                $settings->set($key, '221770000090', SettingType::String);
            }
        }
        if (! Laundry::exists()) {
            Laundry::create(['name' => 'Blanchisserie Démo (fictive)', 'phone' => '770000092', 'address' => 'Adresse fictive, Dakar', 'active' => true]);
        }

        // Bureau
        $admin = Staff::updateOrCreate(['phone' => '221770000001'], [
            'name' => 'Awa Ndiaye', 'password' => $password, 'role' => StaffRole::Admin, 'active' => true,
        ]);
        Staff::updateOrCreate(['phone' => '221770000002'], [
            'name' => 'Moussa Ba', 'password' => $password, 'role' => StaffRole::Coordinator, 'active' => true,
        ]);

        $q = Quartier::pluck('id', 'name');
        $plans = Plan::orderBy('sort_order')->get()->keyBy('name');

        // Livreurs (créés par le bureau en V1)
        $ousmane = Courier::updateOrCreate(['phone' => '221770000003'], [
            'name' => 'Ousmane Sow', 'quartier_id' => $q['Ouakam'], 'transport' => Transport::Moto, 'status' => CourierStatus::Active,
        ]);
        Courier::updateOrCreate(['phone' => '221770000004'], [
            'name' => 'Pape Gueye', 'quartier_id' => $q['Yoff'], 'transport' => Transport::Car, 'status' => CourierStatus::Active,
        ]);

        // Clients : [nom, téléphone, quartier, formule, périodicité, statut, début (jours avant aujourd'hui)]
        $clients = [
            ['Aminata Sarr', '221770000011', 'Mermoz', 'FOTT Essential', Periodicity::Monthly, SubscriptionStatus::Active, 10],
            ['Fatou Diop', '221770000012', 'Ngor', 'FOTT Comfort', Periodicity::Monthly, SubscriptionStatus::Unpaid, null],
            ['Cheikh Ndiaye', '221770000013', 'Ouakam', 'FOTT Privilege', Periodicity::Annual, SubscriptionStatus::Active, 10],
            ['Mariama Faye', '221770000014', 'Yoff', 'FOTT Essential', Periodicity::Monthly, SubscriptionStatus::Expired, 60],
            ['Ibrahima Fall', '221770000015', 'Almadies', 'FOTT Comfort', Periodicity::Monthly, SubscriptionStatus::Unpaid, null],
            // Abonnement qui se termine dans 2 jours : carte « Abonnements à renouveler » du bureau.
            ['Ndeye Diallo', '221770000016', 'Mamelles', 'FOTT Essential', Periodicity::Monthly, SubscriptionStatus::Active, 28],
        ];

        foreach ($clients as [$name, $phone, $quartier, $planName, $periodicity, $status, $startedDaysAgo]) {
            $client = Client::updateOrCreate(['phone' => $phone], [
                'name' => $name, 'quartier_id' => $q[$quartier], 'address' => 'Villa 12, près de la pharmacie (adresse fictive)',
            ]);
            if (! $client->password) {
                $client->password = $password; // même mot de passe de test que le bureau (DEMO_STAFF_PASSWORD)
                $client->save();
            }
            if ($client->subscriptions()->exists()) {
                continue;
            }

            $sub = Subscription::freezeFrom($plans[$planName], $periodicity);
            $sub->client_id = $client->id;
            $sub->preferred_method = PaymentMethod::Wave;

            if ($status !== SubscriptionStatus::Unpaid) {
                $start = now()->subDays($startedDaysAgo);
                $sub->starts_on = $start->toDateString();
                $sub->ends_on = $start->copy()->addMonths($periodicity->months())->subDay()->toDateString();
            }
            $sub->status = $status;
            $sub->save();
            AuditLog::record('Inscription client', $client, $client);

            if ($status !== SubscriptionStatus::Unpaid) {
                $payment = Payment::create([
                    'client_id' => $client->id,
                    'subscription_id' => $sub->id,
                    'type' => PaymentType::Subscription,
                    'amount' => $sub->price,
                    'method' => PaymentMethod::Wave,
                    'transaction_ref' => 'DEMO-'.$sub->reference,
                    'status' => PaymentStatus::Received,
                    'verified_by' => $admin->id,
                    'verified_at' => $sub->starts_on,
                    'paid_at' => $sub->starts_on,
                ]);
                AuditLog::record('Paiement reçu', $admin, $payment, 'Vérifié par le bureau');
                AuditLog::record('Abonnement activé', $admin, $sub, 'Paiement reçu');
            }
        }

        // Une collecte prévue samedi matin pour Aminata, déjà attribuée à Ousmane
        $aminata = Client::where('phone', '221770000011')->firstOrFail();
        $aminataSub = $aminata->subscriptions()->where('status', SubscriptionStatus::Active)->firstOrFail();
        if (! $aminataSub->cycles()->exists()) {
            Cycle::create([
                'client_id' => $aminata->id,
                'subscription_id' => $aminataSub->id,
                'pickup_date' => now()->next('Saturday')->toDateString(),
                'slot' => Slot::Morning,
                'courier_id' => $ousmane->id,
            ]);
        }

        // Relançable sans doublon : tout passe par updateOrCreate / exists(), y compris cette ligne du journal.
        if (! AuditLog::where('action', 'Données de démonstration')->exists()) {
            AuditLog::record('Données de démonstration', null, null, 'DONNÉES DE DÉMONSTRATION');
        }
    }
}
