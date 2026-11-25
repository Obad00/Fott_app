<?php

namespace App\Enums;

enum StaffRole: string implements HasLabel
{
    use Labels;

    case Admin = 'admin';
    case Coordinator = 'coordinateur';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Coordinator => 'Coordinateur',
        };
    }
}
