<?php

namespace App\Support;

/**
 * Montants en FCFA, toujours des entiers. Affichage « 16 000 » avec espace insécable, comme la maquette.
 */
final class Money
{
    public static function format(int $amount): string
    {
        return number_format($amount, 0, '', "\u{00A0}");
    }

    public static function fcfa(int $amount): string
    {
        return self::format($amount)."\u{00A0}FCFA";
    }
}
