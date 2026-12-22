<?php

namespace App\Enums;

enum PaymentMethod: string implements HasLabel
{
    use Labels;

    case Wave = 'wave';
    case OrangeMoney = 'orange_money'; // plus proposé : gardé pour lire les anciens paiements
    case Cash = 'especes';

    /**
     * Moyens acceptés aujourd'hui : Wave (lien marchand) et espèces (dépassement réglé à la livraison).
     *
     * @return list<self>
     */
    public static function accepted(): array
    {
        return [self::Wave, self::Cash];
    }

    public function label(): string
    {
        return match ($this) {
            self::Wave => 'Wave',
            self::OrangeMoney => 'Orange Money',
            self::Cash => 'Espèces',
        };
    }
}
