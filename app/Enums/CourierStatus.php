<?php

namespace App\Enums;

enum CourierStatus: string implements HasLabel
{
    use Labels;

    case Pending = 'en_attente';
    case Active = 'actif';
    case Disabled = 'desactive';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Active => 'Actif',
            self::Disabled => 'Désactivé',
        };
    }
}
