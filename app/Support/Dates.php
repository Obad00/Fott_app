<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Formats de date de la maquette (français, fuseau Africa/Dakar). */
final class Dates
{
    /** « sam. 17 oct. » */
    public static function short(CarbonInterface $d): string
    {
        return $d->locale('fr')->translatedFormat('D j M');
    }

    /** « samedi 17 octobre » */
    public static function long(CarbonInterface $d): string
    {
        return $d->locale('fr')->translatedFormat('l j F');
    }

    /** « 9 h 20 » */
    public static function time(CarbonInterface $d): string
    {
        return $d->format('G').' h '.$d->format('i');
    }

    /** « aujourd’hui à 9 h 20 » ou « 17 octobre à 9 h 20 » */
    public static function when(CarbonInterface $d): string
    {
        $d = $d->copy()->setTimezone(config('app.timezone'));
        $day = $d->isToday() ? 'aujourd’hui' : $d->locale('fr')->translatedFormat('j F');

        return $day.' à '.self::time($d);
    }
}
