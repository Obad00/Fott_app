<?php

namespace App\Enums;

enum PaymentType: string implements HasLabel
{
    use Labels;

    case Subscription = 'abonnement';
    case Overage = 'depassement';

    public function label(): string
    {
        return match ($this) {
            self::Subscription => 'Abonnement',
            self::Overage => 'Dépassement',
        };
    }
}
