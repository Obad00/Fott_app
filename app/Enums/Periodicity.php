<?php

namespace App\Enums;

enum Periodicity: string implements HasLabel
{
    use Labels;

    case Monthly = 'mensuel';
    case Annual = 'annuel';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Par mois',
            self::Annual => 'Par an',
        };
    }

    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Annual => 12,
        };
    }
}
