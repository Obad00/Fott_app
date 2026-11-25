<?php

namespace App\Enums;

/**
 * V1 : le bureau crée directement des paiements « recu ».
 * « a_payer » sert aux dépassements à encaisser, « declare » servira en V2 (« J'ai payé »).
 */
enum PaymentStatus: string implements HasLabel
{
    use Labels;

    case Due = 'a_payer';
    case Declared = 'declare';
    case Received = 'recu';
    case Refused = 'refuse';

    public function label(): string
    {
        return match ($this) {
            self::Due => 'À payer',
            self::Declared => 'Déclaré',
            self::Received => 'Reçu',
            self::Refused => 'Pas reçu',
        };
    }
}
