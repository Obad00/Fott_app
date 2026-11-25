<?php

namespace App\Support;

use App\Enums\CycleStep;
use App\Enums\Slot;
use App\Models\ClosedDay;
use App\Models\Cycle;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Créneaux de collecte : samedi et dimanche, matin (8 h – 12 h) ou après-midi (14 h – 18 h).
 *
 * Un créneau est proposé seulement s'il :
 * - tombe dans les « booking_weeks_ahead » prochaines semaines ;
 * - commence dans plus de « booking_cutoff_hours » heures ;
 * - n'est pas après la date « payé jusqu'au » ;
 * - n'est pas un jour fermé ;
 * - laisse un passage dans la période de forfait de ce jour-là ;
 * - n'est pas complet (« slot_capacity »). Ce dernier point est revérifié sous verrou par RequestPickup.
 */
class PickupSlots
{
    public function __construct(private Settings $settings) {}

    /**
     * Jours et créneaux proposés au client.
     *
     * @return list<array{date: CarbonImmutable, slots: list<Slot>}>
     */
    public function offered(Subscription $subscription): array
    {
        $days = [];
        foreach ($this->candidateDays() as $day) {
            $slots = array_values(array_filter(
                Slot::cases(),
                fn (Slot $slot) => $this->unavailableReason($subscription, $day, $slot) === null
                    && $this->remainingCapacity($day, $slot) > 0,
            ));
            if ($slots) {
                $days[] = ['date' => $day, 'slots' => $slots];
            }
        }

        return $days;
    }

    /** Raison (en français) pour laquelle ce créneau ne peut pas être demandé, hors capacité ; null s'il est possible. */
    public function unavailableReason(Subscription $subscription, CarbonInterface $date, Slot $slot): ?string
    {
        $day = CarbonImmutable::parse($date->toDateString(), config('app.timezone'));

        if (! $day->isWeekend()) {
            return 'Les collectes ont lieu le samedi ou le dimanche.';
        }
        if ($day->gt($this->lastBookableDay())) {
            return 'Ce créneau est trop loin. Choisissez une date dans les prochaines semaines.';
        }
        if ($slot->startsAt($day)->lt(now()->addHours($this->settings->int('booking_cutoff_hours', 12)))) {
            return 'Ce créneau commence trop tôt. Choisissez un autre créneau.';
        }
        if (! $subscription->ends_on || $day->gt($subscription->ends_on)) {
            return 'Ce créneau est après la fin de votre abonnement.';
        }
        if (ClosedDay::where('date', $day->toDateString())->exists()) {
            return 'FOTT ne passe pas ce jour-là. Choisissez un autre jour.';
        }
        $period = $subscription->periodAt($day);
        if (! $period) {
            return 'Ce créneau est en dehors de votre abonnement.';
        }
        if ($subscription->usageIn($period)['cycles'] >= $subscription->cycles_included) {
            return 'Vous avez déjà utilisé tous vos passages pour cette période.';
        }

        return null;
    }

    public function capacity(): int
    {
        return $this->settings->int('slot_capacity', 20);
    }

    /** Places restantes (sans verrou : pour l'affichage). */
    public function remainingCapacity(CarbonInterface $date, Slot $slot): int
    {
        return $this->capacity() - self::bookedCount($date, $slot);
    }

    /** Collectes non annulées du créneau. $lock : lecture verrouillante (dernière version validée), dans une transaction. */
    public static function bookedCount(CarbonInterface $date, Slot $slot, bool $lock = false): int
    {
        return Cycle::query()
            ->where('pickup_date', $date->toDateString())
            ->where('slot', $slot)
            ->where('step', '!=', CycleStep::Cancelled)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->count();
    }

    public function lastBookableDay(): CarbonImmutable
    {
        return CarbonImmutable::today(config('app.timezone'))
            ->addDays(7 * $this->settings->int('booking_weeks_ahead', 2));
    }

    /** @return list<CarbonImmutable> samedis et dimanches d'aujourd'hui au dernier jour proposé */
    private function candidateDays(): array
    {
        $days = [];
        $last = $this->lastBookableDay();
        for ($d = CarbonImmutable::today(config('app.timezone')); $d->lte($last); $d = $d->addDay()) {
            if ($d->isWeekend()) {
                $days[] = $d;
            }
        }

        return $days;
    }
}
