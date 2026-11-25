<?php

namespace App\Models\Concerns;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Normalise « phone » en 221XXXXXXXXX à l'écriture, et expose « phone_display » (77 123 45 67).
 * La validation des formulaires vérifie le format avant : ici on ne fait que ranger.
 */
trait HasPhone
{
    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => Phone::normalize($value) ?? $value,
        );
    }

    protected function phoneDisplay(): Attribute
    {
        return Attribute::make(get: fn () => Phone::format($this->phone));
    }

    public function scopeWherePhone($query, string $phone)
    {
        return $query->where('phone', Phone::normalize($phone) ?? $phone);
    }
}
