<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class UpdateClient
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(Client $client, array $data): Client
    {
        return DB::transaction(function () use ($client, $data) {
            $client->fill($data);
            $changes = $client->getDirty();

            if ($changes !== []) {
                $client->save();

                // Seuls les noms des champs modifiés sont journalisés, pas leurs valeurs
                $this->audit->record('client.updated', $client, null, [
                    'client_number' => $client->client_number,
                    'changed_fields' => array_keys($changes),
                ]);
            }

            return $client;
        });
    }
}
