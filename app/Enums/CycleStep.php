<?php

namespace App\Enums;

/**
 * Étapes d'un passage. Les 5 premières sont le suivi montré au client
 * (« livre » clôt le passage, « annule » est hors parcours).
 */
enum CycleStep: string implements HasLabel
{
    use Labels;

    case Planned = 'planifie';
    case PickedUp = 'recupere';
    case AtLaundry = 'blanchisserie';
    case OutForDelivery = 'en_route';
    case DroppedOff = 'remis';
    case Delivered = 'livre';
    case Cancelled = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Collecte prévue',
            self::PickedUp => 'Linge récupéré',
            self::AtLaundry => 'Au lavage',
            self::OutForDelivery => 'En route',
            self::DroppedOff => 'Livré, à confirmer',
            self::Delivered => 'Livré',
            self::Cancelled => 'Annulé',
        };
    }

    /** Icône (composant x-icon) et pastille du bureau (maquette bur_suivi). */
    public function icon(): string
    {
        return match ($this) {
            self::Planned => 'calendar',
            self::PickedUp => 'bag',
            self::AtLaundry => 'washer',
            self::OutForDelivery => 'truck',
            self::DroppedOff => 'phone',
            self::Delivered => 'check',
            self::Cancelled => 'alert',
        };
    }

    public function pill(): string
    {
        return match ($this) {
            self::DroppedOff => 'pill-warn',
            self::Delivered => 'pill-ok',
            self::Cancelled => 'pill-muted',
            default => 'pill-info',
        };
    }

    /** Colonne qui horodate l'arrivée à cette étape (null pour « planifie » : c'est created_at). */
    public function timestampColumn(): ?string
    {
        return match ($this) {
            self::Planned => null,
            self::PickedUp => 'picked_up_at',
            self::AtLaundry => 'at_laundry_at',
            self::OutForDelivery => 'out_for_delivery_at',
            self::DroppedOff => 'dropped_off_at',
            self::Delivered => 'delivered_at',
            self::Cancelled => 'cancelled_at',
        };
    }

    /** Étape suivante dans le parcours normal, null en fin de parcours. */
    public function next(): ?self
    {
        return match ($this) {
            self::Planned => self::PickedUp,
            self::PickedUp => self::AtLaundry,
            self::AtLaundry => self::OutForDelivery,
            self::OutForDelivery => self::DroppedOff,
            self::DroppedOff => self::Delivered,
            self::Delivered, self::Cancelled => null,
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Delivered, self::Cancelled], true);
    }

    /** @return list<self> étapes d'un passage en cours (ni livré ni annulé) */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isOpen()));
    }
}
