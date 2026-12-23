<?php

namespace App\Support;

/**
 * Téléphones sénégalais : la SEULE fonction de normalisation de l'application.
 * Stockés « 221XXXXXXXXX », affichés « 77 123 45 67 ».
 */
final class Phone
{
    /**
     * Préfixes mobiles sénégalais acceptés (2 premiers chiffres des 9 chiffres nationaux).
     * 70 : Expresso · 75, 76 : Free · 77, 78 : Orange (Sonatel).
     * 71 est également accepté.
     * À compléter ici si un nouvel opérateur ou préfixe apparaît.
     */
    public const MOBILE_PREFIXES = ['70', '71', '75', '76', '77', '78'];

    public const COUNTRY_CODE = '221';

    /**
     * Retourne « 221XXXXXXXXX », ou null si ce n'est pas un mobile sénégalais valide.
     * Accepte les espaces, tirets, points, « +221 », « 00221 » et « 221 » devant.
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if (str_starts_with($digits, '00'.self::COUNTRY_CODE)) {
            $digits = substr($digits, 5);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, self::COUNTRY_CODE)) {
            $digits = substr($digits, 3);
        }

        if (strlen($digits) !== 9 || ! in_array(substr($digits, 0, 2), self::MOBILE_PREFIXES, true)) {
            return null;
        }

        return self::COUNTRY_CODE.$digits;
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

    /** Lien WhatsApp « https://wa.me/221… » (simple lien de discussion, pas d'envoi automatique). */
    public static function whatsappLink(?string $phone): string
    {
        $n = self::normalize($phone);

        return $n ? 'https://wa.me/'.$n : '';
    }
}
