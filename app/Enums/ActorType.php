<?php

namespace App\Enums;

/**
 * Qui a fait l'action (journal, signalements).
 * Les valeurs sont aussi les alias de la morph map : actor_type + actor_id retrouvent le modèle.
 */
enum ActorType: string implements HasLabel
{
    use Labels;

    case Client = 'client';
    case Courier = 'livreur';
    case Staff = 'staff';
    case System = 'systeme';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Client',
            self::Courier => 'Livreur',
            self::Staff => 'Bureau',
            self::System => 'Système',
        };
    }
}
