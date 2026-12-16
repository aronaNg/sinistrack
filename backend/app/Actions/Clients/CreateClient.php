<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Services\AuditLogger;
use App\Services\NumberGenerator;
use Illuminate\Support\Facades\DB;

class CreateClient
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(array $data): Client
    {
        return DB::transaction(function () use ($data) {
            $client = new Client($data);
            $client->client_number = sprintf('CLI-%06d', $this->numbers->next('client'));
            $client->save();

            // L'audit est immuable : on n'y copie pas les données personnelles
            $this->audit->record('client.created', $client, null, ['client_number' => $client->client_number]);

            return $client;
        });
    }
}
