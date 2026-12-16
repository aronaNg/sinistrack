<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeleteClient
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Client $client): void
    {
        DB::transaction(function () use ($client) {
            if ($client->claims()->exists()) {
                throw new ConflictHttpException('Ce client a des sinistres : il ne peut pas être supprimé.');
            }

            $vehiclesCount = $client->vehicles()->count();
            $client->vehicles()->delete();
            $client->delete();

            $this->audit->record('client.deleted', $client, [
                'client_number' => $client->client_number,
                'vehicles_deleted' => $vehiclesCount,
            ]);
        });
    }
}
