<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasPhone;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Client abonné (guard « client ») : téléphone + mot de passe, session longue.
 * Il ne peut se connecter qu'une fois un abonnement payé (enregistré par le bureau) : hasPaid().
 */
class Client extends Authenticatable
{
    use HasFactory, HasPhone;

    protected $fillable = ['name', 'phone', 'quartier_id', 'address', 'lat', 'lng'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Au moins un abonnement payé : condition pour se connecter. Un abonnement ne démarre (starts_on)
     * qu'au premier paiement reçu par le bureau (RecordPayment → ActivateSubscription).
     */
    public function hasPaid(): bool
    {
        return $this->subscriptions()->whereNotNull('starts_on')->exists();
    }

    public function quartier(): BelongsTo
    {
        return $this->belongsTo(Quartier::class);
    }

    /** Partenaire qui a amené le client (code donné à l'inscription), ou null. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Dernier abonnement ni résilié ni classé sans suite (à payer, actif, en pause ou expiré). Pour l'écran, préférer
     * displaySubscription() : avec un renouvellement anticipé, le dernier créé commence plus tard.
     */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->ofMany(['id' => 'max'], fn ($q) => $q->whereNotIn('status', [SubscriptionStatus::Cancelled, SubscriptionStatus::NoFollowUp]));
    }

    /** Abonnements actifs, du plus ancien au plus récent (un renouvellement anticipé en ajoute un qui commence plus tard). */
    public function activeSubscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)
            ->where('status', SubscriptionStatus::Active)
            ->orderBy('starts_on')->orderBy('id');
    }

    /** L'abonnement actif qui couvre ce jour (aujourd'hui par défaut), ou null. */
    public function subscriptionOn(?CarbonInterface $date = null): ?Subscription
    {
        $day = ($date ?? today())->toDateString();

        return $this->activeSubscriptions()
            ->where('starts_on', '<=', $day)
            ->where('ends_on', '>=', $day)
            ->first();
    }

    /** L'abonnement à montrer : celui qui couvre aujourd'hui, sinon le dernier non résilié. */
    public function displaySubscription(): ?Subscription
    {
        return $this->subscriptionOn() ?? $this->currentSubscription()->first();
    }

    /** « Payé jusqu'au » de toute la chaîne d'abonnements actifs (renouvellement compris). */
    public function paidUntil(): ?Carbon
    {
        $max = $this->activeSubscriptions()->max('ends_on');

        return $max ? Carbon::parse(substr((string) $max, 0, 10))->startOfDay() : null;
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
