<?php

namespace App\Actions;

use App\Enums\ActorType;
use App\Enums\CycleStep;
use App\Enums\IncidentCategory;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Incident;
use Illuminate\Validation\ValidationException;

/**
 * Signaler un problème. Côté client : linge manquant ou abîmé, retard, autre.
 * Le problème est rattaché à la dernière collecte non annulée (s'il y en a une).
 * V2 : le livreur signalera aussi par cette Action, avec ses propres catégories.
 */
class ReportIncident
{
    public const CLIENT_CATEGORIES = [
        IncidentCategory::MissingOrDamaged,
        IncidentCategory::Late,
        IncidentCategory::Other,
    ];

    public function handle(Client $client, IncidentCategory $category, ?string $description = null): Incident
    {
        if (! in_array($category, self::CLIENT_CATEGORIES, true)) {
            throw ValidationException::withMessages(['category' => 'Choisissez le type de problème.']);
        }

        $cycle = $client->cycles()
            ->where('step', '!=', CycleStep::Cancelled)
            ->latest('pickup_date')->latest('id')
            ->first();

        $incident = Incident::create([
            'cycle_id' => $cycle?->id,
            'client_id' => $client->id,
            'category' => $category,
            'description' => $description ? trim($description) : null,
            'reported_by_type' => ActorType::Client,
            'reported_by_id' => $client->id,
        ]);

        AuditLog::record('Problème signalé', $client, $incident, $category->label());

        return $incident;
    }
}
