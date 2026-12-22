<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Partner;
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
 * Le client choisit son mot de passe ; il pourra se connecter une fois l'abonnement payé.
 * Un numéro déjà inscrit ne crée pas de doublon : erreur « registered » (renvoi vers la connexion).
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
        string $password,
        ?string $partnerCode = null,
    ): Client {
        $normalized = Phone::normalize($phone)
            ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);

        $zone = Quartier::where('name', $quartier)->where('served', true)->first();
        if (! $zone) {
            throw ValidationException::withMessages(['quartier' => $this->outOfZoneMessage()]);
        }

        // Code partenaire facultatif : vide = aucun partenaire ; rempli mais inconnu ou désactivé = erreur.
        $partner = null;
        $code = Partner::normalizeCode($partnerCode);
        if ($code !== '') {
            $partner = Partner::active()->where('code', $code)->first()
                ?? throw ValidationException::withMessages(['partner_code' => 'Code partenaire inconnu. Vérifiez-le ou laissez la case vide.']);
        }

        $plan = Plan::onSale()->find($planId)
            ?? throw ValidationException::withMessages(['plan_id' => 'Choisissez une formule.']);

        if (Client::where('phone', $normalized)->exists()) {
            throw $this->alreadyRegistered();
        }

        try {
            return DB::transaction(function () use ($name, $normalized, $zone, $address, $lat, $lng, $partner, $plan, $periodicity, $preferredMethod, $password) {
                $client = new Client([
                    'name' => trim($name),
                    'phone' => $normalized,
                    'quartier_id' => $zone->id,
                    'address' => trim($address),
                    'lat' => $lat,
                    'lng' => $lng,
                ]);
                $client->password = $password;
                $client->partner_id = $partner?->id;
                $client->save();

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
            'registered' => 'Ce numéro est déjà inscrit. Connectez-vous avec votre numéro et votre mot de passe.',
        ]);
    }
}
