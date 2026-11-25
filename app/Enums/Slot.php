<?php

namespace App\Enums;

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

    public function hours(): string
    {
        return match ($this) {
            self::Morning => '8 h – 12 h',
            self::Afternoon => '14 h – 18 h',
        };
    }
}
