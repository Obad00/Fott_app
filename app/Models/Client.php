<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasPhone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Client abonné (guard « client ») : pas de mot de passe, session longue + code à 6 chiffres. */
class Client extends Authenticatable
{
    use HasFactory, HasPhone;

    protected $fillable = ['name', 'phone', 'quartier_id', 'address', 'lat', 'lng'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'last_seen_at' => 'datetime',
        ];
    }

    /** Pas de mot de passe côté client : connexion par session longue et code à 6 chiffres. */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function quartier(): BelongsTo
    {
        return $this->belongsTo(Quartier::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** Dernier abonnement non résilié (à payer, actif, en pause ou expiré). */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->ofMany(['id' => 'max'], fn ($q) => $q->where('status', '!=', SubscriptionStatus::Cancelled));
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject');
    }

    /**
     * Empreinte de ce qui s'affiche dans l'espace client (abonnement, collectes, paiements, problèmes).
     * La route JSON de mise à jour ne renvoie que ça : aucune donnée personnelle, jamais de code.
     */
    public function liveFingerprint(): string
    {
        $sub = $this->subscriptions()->latest('id')->first(['id', 'status', 'ends_on', 'updated_at']);

        return substr(sha1(json_encode([
            $this->updated_at?->timestamp,
            $sub?->id, $sub?->status?->value, $sub?->ends_on?->toDateString(), $sub?->updated_at?->timestamp,
            $this->cycles()->count(), $this->cycles()->max('updated_at'),
            $this->payments()->count(), $this->payments()->max('updated_at'),
            $this->incidents()->count(), $this->incidents()->max('updated_at'),
        ])), 0, 16);
    }
}
