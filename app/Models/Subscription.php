<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\Periodicity;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasReference;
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
            'starts_on' => 'date',
            'ends_on' => 'date',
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

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::Active;
    }
}
