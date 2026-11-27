<?php

namespace App\Enums;

enum SubscriptionStatus: string implements HasLabel
{
    use Labels;

    case Unpaid = 'a_payer';
    case Active = 'actif';
    case Paused = 'en_pause';
    case Cancelled = 'resilie';
    case Expired = 'expire';
    case NoFollowUp = 'sans_suite'; // inscrit classé sans suite (jamais payé), distinct de « resilie »

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'À payer',
            self::Active => 'Actif',
            self::Paused => 'En pause',
            self::Cancelled => 'Résilié',
            self::Expired => 'Expiré',
            self::NoFollowUp => 'Sans suite',
        };
    }
}
