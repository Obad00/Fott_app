<?php

namespace App\Models;

use App\Casts\PlainDate;
use App\Enums\CallResult;
use App\Enums\CycleStep;
use App\Enums\PaymentType;
use App\Enums\Slot;
use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Passage (CY-XXXXXX) : collecte du week-end, blanchisserie, retour sous 48 h. */
class Cycle extends Model
{
    use HasFactory, HasReference;

    public const REFERENCE_PREFIX = 'CY';

    protected $fillable = [
        'client_id', 'subscription_id', 'pickup_date', 'slot', 'courier_id', 'laundry_id',
        'weight_kg', 'weighed_kg', 'overage_kg', 'overage_price_per_kg', 'overage_accepted', 'overage_accepted_kg', 'overage_accepted_at',
        'step', 'picked_up_at', 'at_laundry_at', 'out_for_delivery_at', 'dropped_off_at',
        'delivered_at', 'cancelled_at', 'cancel_reason', 'passage_kept', 'call_result', 'called_at', 'called_by',
    ];

    protected $attributes = [
        'step' => 'planifie',
        'overage_kg' => 0,
        'overage_accepted_kg' => 0,
    ];

    protected function casts(): array
    {
        return [
            'pickup_date' => PlainDate::class,
            'slot' => Slot::class,
            'step' => CycleStep::class,
            'call_result' => CallResult::class,
            'weight_kg' => 'integer',
            'weighed_kg' => 'integer',
            'passage_kept' => 'boolean',
            'overage_kg' => 'integer',
            'overage_price_per_kg' => 'integer',
            'overage_accepted' => 'boolean',
            'overage_accepted_kg' => 'integer',
            'overage_accepted_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'at_laundry_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'dropped_off_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'called_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }

    public function calledBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'called_by');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /** Paiements de dépassement de ce passage (jamais supprimés : « annule » si le dépassement tombe à 0). */
    public function overagePayments(): HasMany
    {
        return $this->hasMany(Payment::class)->where('type', PaymentType::Overage);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject');
    }

    /** Montant du dépassement (kilos en plus × prix figé). */
    public function overageAmount(): int
    {
        return $this->overage_kg * (int) $this->overage_price_per_kg;
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('step', CycleStep::open());
    }
}
