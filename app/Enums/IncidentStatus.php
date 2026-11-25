<?php

namespace App\Enums;

enum IncidentStatus: string implements HasLabel
{
    use Labels;

    case Open = 'ouvert';
    case Resolved = 'resolu';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Ouvert',
            self::Resolved => 'Résolu',
        };
    }
}
