<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\SettingType;
use App\Models\AuditLog;
use App\Models\ClosedDay;
use App\Models\Cycle;
use App\Models\Laundry;
use App\Models\Plan;
use App\Models\Quartier;
use App\Models\Staff;
use App\Support\Phone;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Réglages (Administrateur seulement) : formules, règles, quartiers, blanchisseries, jours sans collecte.
 * Chaque changement est journalisé (avant / après). Un changement de prix ne touche jamais un
 * abonnement existant (prix, kilos et passages sont figés sur l'abonnement).
 */
class ManageSettings
{
    public const RULES = ['overage_price_per_kg', 'slot_capacity', 'annual_discount_pct', 'return_hours', 'booking_weeks_ahead', 'booking_cutoff_hours'];

    public function __construct(private Settings $settings) {}

    /** @param array{name: string, quota_kg: int, cycles_included: int, monthly_price: int, annual_price: int, on_sale: bool} $data */
    public function updatePlan(Staff $staff, Plan $plan, array $data, string $reason): Plan
    {
        $this->requireReason($reason);
        $before = $plan->only(array_keys($data));
        $plan->update($data);
        AuditLog::record('Formule modifiée', $staff, $plan, trim($reason), ['avant' => $before, 'après' => $plan->only(array_keys($data))]);

        return $plan;
    }

    /**
     * @param  array<string, int>  $ints  règles entières (RULES)
     * @param  list<string>  $contactPhones
     */
    public function updateRules(Staff $staff, array $ints, string $paymentNumber, array $contactPhones, string $whatsapp, string $reason): void
    {
        $this->requireReason($reason);
        $phones = [];
        foreach ($contactPhones as $p) {
            $phones[] = Phone::normalize($p) ?? throw ValidationException::withMessages(['contact_phones' => 'Numéro FOTT invalide : '.$p]);
        }
        $pay = Phone::normalize($paymentNumber) ?? throw ValidationException::withMessages(['payment_number' => 'Numéro Wave / Orange Money invalide.']);
        $wa = Phone::normalize($whatsapp) ?? throw ValidationException::withMessages(['contact_whatsapp' => 'Numéro WhatsApp invalide.']);

        $new = $ints + ['payment_number' => $pay, 'contact_phones' => $phones, 'contact_whatsapp' => $wa];
        $before = array_intersect_key($this->settings->all(), $new);
        foreach ($new as $key => $value) {
            $type = in_array($key, self::RULES, true) ? SettingType::Integer : ($key === 'contact_phones' ? SettingType::List : SettingType::String);
            $this->settings->set($key, $value, $type);
        }
        $after = array_intersect_key($this->settings->all(), $new);
        AuditLog::record('Règles modifiées', $staff, null, trim($reason), ['avant' => $before, 'après' => $after]);
    }

    public function setQuartier(Staff $staff, string $name, bool $served, string $reason): Quartier
    {
        $this->requireReason($reason);
        $name = trim($name);
        $quartier = Quartier::firstOrNew(['name' => $name]);
        $before = $quartier->exists ? $quartier->served : null;
        $quartier->served = $served;
        $quartier->save();
        AuditLog::record($served ? 'Quartier desservi' : 'Quartier retiré', $staff, $quartier, trim($reason), ['avant' => $before, 'après' => $served]);

        return $quartier;
    }

    /** @param array{name: string, phone: ?string, address: ?string, active: bool} $data */
    public function saveLaundry(Staff $staff, ?Laundry $laundry, array $data): Laundry
    {
        if ($data['phone'] !== null && $data['phone'] !== '') {
            $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Écrivez un numéro valide, par exemple 77 123 45 67.']);
        }
        $laundry ??= new Laundry;
        $before = $laundry->exists ? $laundry->only(array_keys($data)) : null;
        $laundry->fill($data)->save();
        AuditLog::record($before ? 'Blanchisserie modifiée' : 'Blanchisserie ajoutée', $staff, $laundry, null, ['avant' => $before, 'après' => $laundry->only(array_keys($data))]);

        return $laundry;
    }

    /** Fermer un jour : refusé si des collectes (non annulées) existent déjà ce jour-là, listées dans le message. */
    public function addClosedDay(Staff $staff, CarbonImmutable $date, ?string $reason): ClosedDay
    {
        if ($date->lt(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['date' => 'Choisissez une date à venir.']);
        }
        if (ClosedDay::where('date', $date->toDateString())->exists()) {
            throw ValidationException::withMessages(['date' => 'Ce jour est déjà fermé.']);
        }
        $refs = Cycle::where('pickup_date', $date->toDateString())->where('step', '!=', CycleStep::Cancelled)->orderBy('id')->pluck('reference');
        if ($refs->isNotEmpty()) {
            throw ValidationException::withMessages(['date' => 'Des collectes sont déjà prévues ce jour-là : '.$refs->implode(', ').'. Déplacez-les ou annulez-les d’abord.']);
        }

        $day = ClosedDay::create(['date' => $date, 'reason' => $reason ? trim($reason) : null]);
        AuditLog::record('Jour sans collecte ajouté', $staff, $day, $day->reason);

        return $day;
    }

    public function removeClosedDay(Staff $staff, ClosedDay $day): void
    {
        AuditLog::record('Jour sans collecte retiré', $staff, null, $day->reason, ['date' => $day->date->toDateString()]);
        $day->delete();
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
    }
}
