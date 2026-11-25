<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\IncidentCategory;
use App\Enums\IncidentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Problème signalé (par le client, le bureau, et en V2 le livreur). */
class Incident extends Model
{
    use HasFactory;

    protected $fillable = [
        'cycle_id', 'client_id', 'category', 'description', 'reported_by_type', 'reported_by_id',
        'status', 'resolution', 'resolved_by', 'resolved_at',
    ];

    protected $attributes = [
        'status' => 'ouvert',
    ];

    protected function casts(): array
    {
        return [
            'category' => IncidentCategory::class,
            'status' => IncidentStatus::class,
            'reported_by_type' => ActorType::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Client, Courier ou Staff selon reported_by_type (null pour « systeme »). */
    public function reporter(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reported_by_type', 'reported_by_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', IncidentStatus::Open);
    }
}
