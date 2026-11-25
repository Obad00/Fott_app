<?php

namespace App\Enums;

/** Résultat de l'appel de confirmation de livraison. */
enum CallResult: string implements HasLabel
{
    use Labels;

    case Confirmed = 'confirme';
    case NoAnswer = 'pas_de_reponse';
    case Disputed = 'conteste';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => 'Confirmé',
            self::NoAnswer => 'Pas de réponse',
            self::Disputed => 'Contesté',
        };
    }
}
