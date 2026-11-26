<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Enums\CycleStep;
use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasReference;
use App\Support\Period;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Abonnement (AB-XXXXXX). Prix, kilos et passages sont figés à la création :
 * modifier une formule ne change pas un abonnement existant.
 */
class Subscription extends Model
{
    use HasFactory, HasReference;

    public const REFERENCE_PREFIX = 'AB';

    protected $fillable = [
        'client_id', 'plan_id', 'periodicity', 'price', 'quota_kg', 'cycles_included',
        'starts_on', 'ends_on', 'status', 'preferred_method', 'paused_at', 'cancelled_at',
    ];

    protected $attributes = [
        'status' => 'a_payer',
    ];

    protected function casts(): array
    {
        return [
            'periodicity' => Periodicity::class,
            'status' => SubscriptionStatus::class,
            'preferred_method' => PaymentMethod::class,
            'price' => 'integer',
            'quota_kg' => 'integer',
            'cycles_included' => 'integer',
            'starts_on' => PlainDate::class,
            'ends_on' => PlainDate::class,
            'paused_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Nouvel abonnement « à payer » avec prix et forfait copiés depuis la formule. */
    public static function freezeFrom(Plan $plan, Periodicity $periodicity): self
    {
        return new self([
            'plan_id' => $plan->id,
            'periodicity' => $periodicity,
            'price' => $plan->priceFor($periodicity),
            'quota_kg' => $plan->quota_kg,
            'cycles_included' => $plan->cycles_included,
            'status' => SubscriptionStatus::Unpaid,
        ]);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', SubscriptionStatus::Active);
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::Active;
    }

    /** « Payé jusqu'au » : veille du même jour, N mois plus tard (31 janv. + 1 mois → 27 févr.). */
    public static function endsOnFor(CarbonInterface $startsOn, Periodicity $periodicity): CarbonImmutable
    {
        return CarbonImmutable::parse($startsOn->toDateString())
            ->addMonthsNoOverflow($periodicity->months())
            ->subDay();
    }

    /**
     * Période de forfait qui contient $date (aujourd'hui par défaut), ou null hors abonnement.
     *
     * La période part du jour de début, pas du mois calendaire : commencé le 18, l'abonnement
     * a ses périodes du 18 au 17 du mois suivant. L'annuel se découpe en 12 périodes de la même
     * façon. Chaque début est calculé depuis la date de départ (pas de dérive après février) :
     * commencé le 31 janvier → 31 janv.–27 févr., 28 févr.–30 mars, 31 mars–30 avr.
     */
    public function periodAt(?CarbonInterface $date = null): ?Period
    {
        if (! $this->starts_on || ! $this->ends_on) {
            return null;
        }
        $start = CarbonImmutable::parse($this->starts_on->toDateString());
        $end = CarbonImmutable::parse($this->ends_on->toDateString());
        $day = CarbonImmutable::parse(($date ?? now())->toDateString());

        if ($day->lt($start) || $day->gt($end)) {
            return null;
        }

        // Nombre de périodes entières déjà écoulées (12 au plus pour un annuel).
        $months = 0;
        while ($start->addMonthsNoOverflow($months + 1)->lte($day)) {
            $months++;
        }

        $periodStart = $start->addMonthsNoOverflow($months);
        $periodEnd = $start->addMonthsNoOverflow($months + 1)->subDay();

        return new Period($periodStart, $periodEnd->min($end));
    }

    /**
     * Ce qui est consommé sur une période : passages (collectes non annulées dont la date tombe
     * dans la période) et kilos pesés. Rien ne passe à la période suivante.
     *
     * @return array{cycles: int, kg: int}
     */
    public function usageIn(Period $period): array
    {
        $row = $this->cycles()
            ->whereBetween('pickup_date', [$period->start->toDateString(), $period->end->toDateString()])
            // Passages : non annulés, ou annulés après récupération sans « rendre le passage ».
            // Kilos : jamais ceux d'un passage annulé.
            ->selectRaw('sum(case when step <> ? or passage_kept = ? then 1 else 0 end) as n', [CycleStep::Cancelled->value, true])
            ->selectRaw('coalesce(sum(case when step <> ? then weight_kg else 0 end), 0) as kg', [CycleStep::Cancelled->value])
            ->toBase()
            ->first();

        return ['cycles' => (int) $row->n, 'kg' => (int) $row->kg];
    }
}
