<?php

namespace App\Models;

use App\Enums\Periodicity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Formule (FOTT Essential, Comfort, Privilege). Les valeurs sont modifiables dans les Réglages. */
class Plan extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'quota_kg', 'cycles_included', 'monthly_price', 'annual_price', 'on_sale', 'sort_order'];

    protected function casts(): array
    {
        return [
            'quota_kg' => 'integer',
            'cycles_included' => 'integer',
            'monthly_price' => 'integer',
            'annual_price' => 'integer',
            'on_sale' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function priceFor(Periodicity $periodicity): int
    {
        return $periodicity === Periodicity::Annual ? $this->annual_price : $this->monthly_price;
    }

    /** Prix annuel conseillé : 12 mois moins la réduction (réglage annual_discount_pct). */
    public static function suggestedAnnualPrice(int $monthlyPrice, int $discountPct): int
    {
        return intdiv($monthlyPrice * 12 * (100 - $discountPct), 100);
    }

    public function scopeOnSale(Builder $query): void
    {
        $query->where('on_sale', true)->orderBy('sort_order')->orderBy('monthly_price');
    }
}
