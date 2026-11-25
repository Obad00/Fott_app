<?php

namespace App\Enums;

enum Transport: string implements HasLabel
{
    use Labels;

    case Moto = 'moto';
    case Car = 'voiture';
    case Other = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Moto => 'Moto',
            self::Car => 'Voiture',
            self::Other => 'Autre',
        };
    }
}
