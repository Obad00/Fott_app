<?php

namespace App\Casts;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Date sans heure, toujours enregistrée « AAAA-MM-JJ ».
 * Le cast « date » de Laravel écrit « AAAA-MM-JJ 00:00:00 » sur SQLite (mais « AAAA-MM-JJ » sur MySQL) :
 * les comparaisons where('pickup_date', '2026-11-28') ou whereBetween sur des jours différaient selon la base.
 */
class PlainDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse(substr((string) $value, 0, 10))->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof CarbonInterface ? $value->toDateString() : Carbon::parse($value)->toDateString();
    }
}
