<?php

namespace App\Actions;

use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Incident;
use App\Models\Laundry;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * « Étape suivante » : récupéré → au lavage → en route → livré, à confirmer.
 * - « récupéré » se fait par la pesée (RecordWeight), « livré » par l'appel (ConfirmDeliveryByCall).
 * - « au lavage » exige une blanchisserie (choisie d'office s'il n'y en a qu'une active)
 *   et aucun refus de dépassement ouvert.
 * - $from = l'étape que le bureau voyait : si le passage a déjà bougé (double clic, deux écrans),
 *   rien n'est fait. Deux « Étape suivante » simultanées = une seule étape.
 *
 * Verrous (règle commune) : 2) le passage. En groupe : un passage à la fois, par id croissant,
 * chacun dans sa transaction ; les passages refusés sont ignorés et listés.
 */
class AdvanceCycleStep
{
    /** Uniquement pour le test de concurrence (pause après les vérifications). Toujours null ailleurs. */
    public static ?\Closure $afterChecks = null;

    public function handle(Staff $staff, Cycle $cycle, CycleStep $from, ?Laundry $laundry = null): Cycle
    {
        return DB::transaction(function () use ($staff, $cycle, $from, $laundry) {
            $cycle = Cycle::whereKey($cycle->id)->lockForUpdate()->firstOrFail();

            if ($cycle->step !== $from) {
                throw ValidationException::withMessages(['step' => $cycle->reference.' a déjà changé d’étape (maintenant : '.mb_strtolower($cycle->step->label()).').']);
            }
            $next = match ($from) {
                CycleStep::Planned => throw ValidationException::withMessages(['step' => $cycle->reference.' : pesez d’abord le linge.']),
                CycleStep::DroppedOff => throw ValidationException::withMessages(['step' => $cycle->reference.' : la livraison se confirme par l’appel.']),
                CycleStep::Delivered, CycleStep::Cancelled => throw ValidationException::withMessages(['step' => $cycle->reference.' est terminé.']),
                default => $from->next(),
            };

            $data = [];
            if ($next === CycleStep::AtLaundry) {
                $refused = Incident::where('cycle_id', $cycle->id)->where('category', IncidentCategory::Refused)->where('status', IncidentStatus::Open)->exists();
                if ($refused) {
                    throw ValidationException::withMessages(['step' => $cycle->reference.' : dépassement refusé, résolvez le problème avant le lavage.']);
                }
                $laundry ??= $cycle->laundry_id ? Laundry::find($cycle->laundry_id) : self::defaultLaundry();
                if (! $laundry || ! $laundry->active) {
                    throw ValidationException::withMessages(['step' => $cycle->reference.' : choisissez la blanchisserie.']);
                }
                $cycle->laundry_id = $laundry->id;
                $data['blanchisserie'] = $laundry->name;
            }

            if (self::$afterChecks) {
                (self::$afterChecks)();
            }

            $cycle->step = $next;
            $cycle->{$next->timestampColumn()} = now();
            $cycle->save();
            AuditLog::record($next->label(), $staff, $cycle, null, $data ?: null);

            return $cycle;
        });
    }

    /**
     * @param  array<int, CycleStep>  $items  id du passage => étape vue par le bureau
     * @return array{advanced: list<Cycle>, skipped: list<string>} skipped = messages des passages ignorés
     */
    public function many(Staff $staff, array $items, ?Laundry $laundry = null): array
    {
        ksort($items);
        $advanced = $skipped = [];
        foreach ($items as $id => $from) {
            $cycle = Cycle::find($id);
            if (! $cycle) {
                continue;
            }
            try {
                $advanced[] = $this->handle($staff, $cycle, $from, $laundry);
            } catch (ValidationException $e) {
                $skipped[] = collect($e->errors())->flatten()->first();
            }
        }

        return ['advanced' => $advanced, 'skipped' => $skipped];
    }

    /** La seule blanchisserie active, ou null s'il faut choisir. */
    public static function defaultLaundry(): ?Laundry
    {
        $active = Laundry::active()->limit(2)->get();

        return $active->count() === 1 ? $active->first() : null;
    }
}
