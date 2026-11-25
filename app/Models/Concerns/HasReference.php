<?php

namespace App\Models\Concerns;

/**
 * Référence lisible générée à la création : préfixe + 6 chiffres (AB-048213, PA-…, CY-…).
 * Le modèle déclare `public const REFERENCE_PREFIX = 'AB';`. La colonne « reference » est unique en base.
 */
trait HasReference
{
    public static function bootHasReference(): void
    {
        static::creating(function (self $model) {
            if (empty($model->reference)) {
                $model->reference = static::newReference();
            }
        });
    }

    public static function newReference(): string
    {
        do {
            $ref = static::REFERENCE_PREFIX.'-'.str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        } while (static::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
