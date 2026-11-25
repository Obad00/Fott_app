<?php

use App\Support\Money;
use App\Support\Phone;

// Petites aides d'affichage pour les vues Blade.

if (! function_exists('money')) {
    /** 16000 → « 16 000 » (espace insécable). */
    function money(int $amount): string
    {
        return Money::format($amount);
    }
}

if (! function_exists('phone_display')) {
    /** 221771234567 → « 77 123 45 67 ». */
    function phone_display(?string $phone): string
    {
        return Phone::format($phone);
    }
}

if (! function_exists('phone_tel')) {
    /** 221771234567 → « tel:+221771234567 ». */
    function phone_tel(?string $phone): string
    {
        return Phone::telLink($phone);
    }
}
