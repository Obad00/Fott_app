<?php

namespace App\Models;

use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/** Partenaire apporteur de clients : le client donne (s'il le veut) le code du partenaire à l'inscription. */
class Partner extends Model
{
    use HasPhone;

    /** Lettres et chiffres faciles à lire et à dicter : ni O/0, ni I/1/L. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const CODE_LENGTH = 6;

    // « code » n'est pas modifiable par formulaire : il est généré à la création (generateCode).
    protected $fillable = ['name', 'phone', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** Codes comparés sans tenir compte des espaces ni de la casse. */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', (string) $code));
    }

    /** Nouveau code aléatoire, absent de la table (ex. « K7RM2Q »). */
    public static function generateCode(): string
    {
        for ($try = 0; $try < 20; $try++) {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            if (! self::where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Impossible de générer un code partenaire libre.');
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
