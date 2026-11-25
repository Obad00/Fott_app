<?php

namespace App\Models;

use App\Enums\SettingType;
use Illuminate\Database\Eloquent\Model;

/** Réglage typé. Lire via App\Support\Settings plutôt que directement. */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'type', 'label'];

    protected function casts(): array
    {
        return ['type' => SettingType::class];
    }

    public function typedValue(): mixed
    {
        return match ($this->type) {
            SettingType::Integer => (int) $this->value,
            SettingType::Boolean => (bool) $this->value,
            SettingType::List => json_decode($this->value ?? '[]', true) ?: [],
            default => $this->value,
        };
    }

    public function setTypedValue(mixed $value): void
    {
        $this->value = match ($this->type) {
            SettingType::Integer => (string) (int) $value,
            SettingType::Boolean => $value ? '1' : '0',
            SettingType::List => json_encode(array_values((array) $value), JSON_UNESCAPED_UNICODE),
            default => $value === null ? null : (string) $value,
        };
    }
}
