<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Quartier;
use Illuminate\Validation\ValidationException;

/** « Mes infos » : nom, quartier (desservi), adresse et repère, position. Le téléphone ne change pas ici. */
class UpdateClientInfo
{
    public function __construct(private RegisterClient $register) {}

    public function handle(Client $client, string $name, string $quartier, string $address, ?float $lat, ?float $lng): Client
    {
        $zone = Quartier::where('name', $quartier)->where('served', true)->first()
            ?? throw ValidationException::withMessages(['quartier' => $this->register->outOfZoneMessage()]);

        $client->fill([
            'name' => trim($name),
            'quartier_id' => $zone->id,
            'address' => trim($address),
            'lat' => $lat ?? $client->lat,
            'lng' => $lng ?? $client->lng,
        ]);

        if ($client->isDirty()) {
            $before = array_intersect_key($client->getOriginal(), $client->getDirty());
            $client->save();
            AuditLog::record('Infos client modifiées', $client, $client, null, [
                'avant' => $before,
                'après' => $client->only(array_keys($before)),
            ]);
        }

        return $client;
    }
}
