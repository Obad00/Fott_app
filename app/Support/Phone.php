<?php

namespace App\Support;

/**
 * Téléphones sénégalais : stockés « 221XXXXXXXXX », affichés « 77 123 45 67 ».
 */
final class Phone
{
    /** Mobiles (70, 71, 75, 76, 77, 78) et fixes (33). */
    private const PATTERN = '/^(7[0-8]|33)\d{7}$/';

    /** Retourne « 221XXXXXXXXX », ou null si le numéro n'est pas un numéro sénégalais valide. */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $input) ?? '';
        if (str_starts_with($digits, '00221')) {
            $digits = substr($digits, 5);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '221')) {
            $digits = substr($digits, 3);
        }

        return preg_match(self::PATTERN, $digits) ? '221'.$digits : null;
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** « 221771234567 » → « 77 123 45 67 » (renvoie l'entrée telle quelle si elle n'est pas reconnue). */
    public static function format(?string $phone): string
    {
        $n = self::normalize($phone);
        if ($n === null) {
            return (string) $phone;
        }
        $d = substr($n, 3);

        return substr($d, 0, 2).' '.substr($d, 2, 3).' '.substr($d, 5, 2).' '.substr($d, 7, 2);
    }

    /** Lien « tel:+221… » */
    public static function telLink(?string $phone): string
    {
        $n = self::normalize($phone);

        return $n ? 'tel:+'.$n : '';
    }
}
