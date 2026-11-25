<?php

namespace App\Models;

use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Blanchisserie partenaire. */
class Laundry extends Model
{
    use HasFactory, HasPhone;

    protected $fillable = ['name', 'phone', 'address', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
