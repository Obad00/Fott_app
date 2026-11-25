<?php

namespace App\Enums;

enum PaymentMethod: string implements HasLabel
{
    use Labels;

    case Wave = 'wave';
    case OrangeMoney = 'orange_money';
    case Cash = 'especes';

    public function label(): string
    {
        return match ($this) {
            self::Wave => 'Wave',
            self::OrangeMoney => 'Orange Money',
            self::Cash => 'Espèces',
        };
    }
}
