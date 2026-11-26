<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Journal des actions sensibles. Une ligne n'est jamais modifiée ni supprimée.
 * Toute correction manuelle (poids, étape, réglage, statut) écrit une ligne avec son motif.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['action', 'actor_type', 'actor_id', 'reason', 'subject_type', 'subject_id', 'data', 'ip'];

    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'data' => 'array',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Client, Courier ou Staff selon actor_type (null pour « systeme »). */
    public function actor(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'actor_type', 'actor_id');
    }

    /** Nom de l'acteur pour l'affichage (« Système » si aucun). */
    public function actorName(): string
    {
        static $cache = [];
        if ($this->actor_type === ActorType::System || ! $this->actor_id) {
            return 'Système';
        }
        $key = $this->actor_type->value.':'.$this->actor_id;

        return $cache[$key] ??= (match ($this->actor_type) {
            ActorType::Client => Client::find($this->actor_id)?->name,
            ActorType::Courier => Courier::find($this->actor_id)?->name,
            ActorType::Staff => Staff::find($this->actor_id)?->name,
            default => null,
        }) ?? $this->actor_type->label();
    }

    /**
     * Écrit une ligne. $actor : un Client, un Courier, un Staff, ou null pour le système.
     *
     * @param  array<string, mixed>|null  $data
     */
    public static function record(string $action, ?Model $actor = null, ?Model $subject = null, ?string $reason = null, ?array $data = null): self
    {
        return self::create([
            'action' => $action,
            'actor_type' => match (true) {
                $actor instanceof Client => ActorType::Client,
                $actor instanceof Courier => ActorType::Courier,
                $actor instanceof Staff => ActorType::Staff,
                default => ActorType::System,
            },
            'actor_id' => $actor?->getKey(),
            'reason' => $reason,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'data' => $data,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
