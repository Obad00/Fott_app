<?php

namespace App\Enums;

enum IncidentCategory: string implements HasLabel
{
    use Labels;

    case MissingOrDamaged = 'linge_manquant_abime';
    case Late = 'retard';
    case ClientAbsent = 'client_absent';
    case Refused = 'refus';
    case AddressNotFound = 'adresse_introuvable';
    case NotReady = 'linge_pas_pret';
    case Other = 'autre';
    case ContestedDelivery = 'livraison_contestee'; // « Il conteste » à l'appel de confirmation (LOT 2b)

    public function label(): string
    {
        return match ($this) {
            self::MissingOrDamaged => 'Linge manquant ou abîmé',
            self::Late => 'Retard',
            self::ClientAbsent => 'Client absent',
            self::Refused => 'Refus',
            self::AddressNotFound => 'Adresse introuvable',
            self::NotReady => 'Linge pas prêt',
            self::Other => 'Autre',
            self::ContestedDelivery => 'Livraison contestée',
        };
    }
}
