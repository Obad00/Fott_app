<?php

namespace App\Support;

use App\Enums\SettingType;
use App\Models\Setting;

/**
 * Réglages clé / valeur typés (table « settings »), chargés une fois par requête.
 * Rien n'est écrit en dur : prix du kilo en plus, capacité des créneaux, réduction annuelle…
 */
class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = Setting::query()->get()
                ->mapWithKeys(fn (Setting $s) => [$s->key => $s->typedValue()])
                ->all();
        }

        return $this->cache;
    }

    public function set(string $key, mixed $value, ?SettingType $type = null, ?string $label = null): Setting
    {
        $setting = Setting::firstOrNew(['key' => $key]);
        if ($type) {
            $setting->type = $type;
        }
        if ($label !== null) {
            $setting->label = $label;
        }
        $setting->setTypedValue($value);
        $setting->save();
        $this->cache = null;

        return $setting;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
