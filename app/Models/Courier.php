<?php

namespace App\Models;

use App\Enums\CourierStatus;
use App\Enums\Transport;
use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Livreur. V1 : géré par le bureau, sans connexion. */
class Courier extends Model
{
    use HasFactory, HasPhone;

    protected $fillable = ['name', 'phone', 'quartier_id', 'transport', 'status'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'transport' => Transport::class,
            'status' => CourierStatus::class,
        ];
    }

    public function quartier(): BelongsTo
    {
        return $this->belongsTo(Quartier::class);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', CourierStatus::Active);
    }
}
