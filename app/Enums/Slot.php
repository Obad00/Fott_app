<?php

namespace App\Enums;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

enum Slot: string implements HasLabel
{
    use Labels;

    case Morning = 'matin';
    case Afternoon = 'apres_midi';

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Matin',
            self::Afternoon => 'Après-midi',
        };
    }

    /** Heure de début du créneau, à Dakar. */
    public function startsAt(CarbonInterface $date): CarbonImmutable
    {
        $hour = match ($this) {
            self::Morning => 8,
            self::Afternoon => 14,
        };

        return CarbonImmutable::parse($date->toDateString(), config('app.timezone'))->setTime($hour, 0);
    }

    public function hours(): string
    {
        return match ($this) {
            self::Morning => '8 h – 12 h',
            self::Afternoon => '14 h – 18 h',
        };
    }
}
