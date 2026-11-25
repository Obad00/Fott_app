<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Subscription;
use App\Support\Phone;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inscription : crée le client et son abonnement « à payer », au prix figé de la formule.
 * Un numéro déjà inscrit ne crée pas de doublon : erreur « registered » (renvoi vers Retrouver mon espace).
 */
class RegisterClient
{
    public function __construct(private Settings $settings) {}

    public function handle(
        string $name,
        string $phone,
        string $quartier,
        string $address,
        ?float $lat,
        ?float $lng,
        int $planId,
        Periodicity $periodicity,
        PaymentMethod $preferredMethod,
    ): Client {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);

        $zone = Quartier::where('name', $quartier)->where('served', true)->first();
        if (! $zone) {
            throw ValidationException::withMessages(['quartier' => $this->outOfZoneMessage()]);
        }

        $plan = Plan::onSale()->find($planId)
            ?? throw ValidationException::withMessages(['plan_id' => 'Choisissez une formule.']);

        if (Client::where('phone', $normalized)->exists()) {
            throw $this->alreadyRegistered();
        }

        try {
            return DB::transaction(function () use ($name, $normalized, $zone, $address, $lat, $lng, $plan, $periodicity, $preferredMethod) {
                $client = Client::create([
                    'name' => trim($name),
                    'phone' => $normalized,
                    'quartier_id' => $zone->id,
                    'address' => trim($address),
                    'lat' => $lat,
                    'lng' => $lng,
                ]);

                $subscription = Subscription::freezeFrom($plan, $periodicity);
                $subscription->client_id = $client->id;
                $subscription->preferred_method = $preferredMethod;
                $subscription->save();

                AuditLog::record('Inscription client', $client, $subscription);

                return $client;
            });
        } catch (UniqueConstraintViolationException) {
            // Deux envois simultanés du même numéro : le second tombe ici.
            throw $this->alreadyRegistered();
        }
    }

    public function outOfZoneMessage(): string
    {
        $phone = $this->settings->get('contact_phones', [])[0] ?? null;

        return 'Nous ne passons pas encore dans ce quartier.'.($phone ? ' Appelez le '.Phone::format($phone).'.' : '');
    }

    private function alreadyRegistered(): ValidationException
    {
        return ValidationException::withMessages([
            'registered' => 'Ce numéro est déjà inscrit. Retrouvez votre espace avec votre numéro.',
        ]);
    }
}
