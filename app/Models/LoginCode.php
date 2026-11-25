<?php

namespace App\Models;

use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Code à 6 chiffres pour « Retrouver mon espace ».
 *
 * Règles :
 * - la vérification se fait uniquement par le hash (Hash::check sur code_hash) ;
 * - code_encrypted (V1 : le bureau dicte le code) passe à null dès que le code est utilisé,
 *   expiré ou bloqué après le nombre maximal d'essais ;
 * - un nouveau code invalide les anciens codes du même numéro ;
 * - seul le bureau (Staff) peut lire le code : voir codeForStaff(). Il est dans $hidden,
 *   donc jamais sérialisé (JSON, toArray, réponses côté client, route de mise à jour).
 */
class LoginCode extends Model
{
    use HasPhone;

    protected $fillable = ['phone', 'code_hash', 'code_encrypted', 'expires_at', 'attempts', 'used_at', 'requested_ip'];

    protected $hidden = ['code_hash', 'code_encrypted'];

    protected function casts(): array
    {
        return [
            'code_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public static function maxAttempts(): int
    {
        return (int) config('fott.login_code.max_attempts');
    }

    /**
     * Crée un nouveau code pour ce numéro et invalide les précédents.
     *
     * @return array{0: self, 1: string} le modèle et le code en clair (à transmettre, jamais à journaliser)
     */
    public static function issue(string $phone, ?string $ip = null): array
    {
        $plain = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $code = DB::transaction(function () use ($phone, $plain, $ip) {
            static::query()->wherePhone($phone)->pending()->update([
                'expires_at' => now(),
                'code_encrypted' => null,
            ]);

            return static::create([
                'phone' => $phone,
                'code_hash' => Hash::make($plain),
                'code_encrypted' => $plain,
                'expires_at' => now()->addMinutes((int) config('fott.login_code.ttl_minutes')),
                'requested_ip' => $ip,
            ]);
        });

        return [$code, $plain];
    }

    /** Dernier code encore valable pour ce numéro. */
    public static function latestUsableFor(string $phone): ?self
    {
        return static::query()->wherePhone($phone)->pending()->latest('id')->first();
    }

    /**
     * Vérifie un code saisi. Compte l'essai, consomme le code s'il est bon,
     * efface la copie chiffrée s'il est utilisé ou bloqué.
     */
    public function verify(string $input): bool
    {
        if (! $this->isUsable()) {
            $this->forgetReadableCode();

            return false;
        }

        if (Hash::check($input, $this->code_hash)) {
            $this->forceFill(['used_at' => now(), 'code_encrypted' => null])->save();

            return true;
        }

        $this->attempts++;
        if ($this->attempts >= static::maxAttempts()) {
            $this->code_encrypted = null;
        }
        $this->save();

        return false;
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->attempts < static::maxAttempts();
    }

    /** Le code en clair, pour le bureau uniquement, et seulement tant qu'il est valable. */
    public function codeForStaff(Staff $staff): ?string
    {
        if (! $staff->active || ! $this->isUsable()) {
            return null;
        }

        return $this->code_encrypted;
    }

    public function forgetReadableCode(): void
    {
        if ($this->getRawOriginal('code_encrypted') !== null) {
            $this->forceFill(['code_encrypted' => null])->save();
        }
    }

    /** Efface les copies chiffrées des codes expirés ou bloqués (tâche planifiée). */
    public static function purgeReadableCodes(): int
    {
        return static::query()
            ->whereNotNull('code_encrypted')
            ->where(fn (Builder $q) => $q
                ->where('expires_at', '<=', now())
                ->orWhereNotNull('used_at')
                ->orWhere('attempts', '>=', static::maxAttempts()))
            ->update(['code_encrypted' => null]);
    }

    public function scopePending(Builder $query): void
    {
        $query->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('attempts', '<', static::maxAttempts());
    }
}
