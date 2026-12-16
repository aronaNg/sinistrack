<?php

namespace App\Actions\Vehicles;

use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeleteVehicle
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Vehicle $vehicle): void
    {
        DB::transaction(function () use ($vehicle) {
            if ($vehicle->claims()->exists()) {
                throw new ConflictHttpException('Ce véhicule est rattaché à des sinistres : il ne peut pas être supprimé.');
            }

            $vehicle->delete();

            $this->audit->record('vehicle.deleted', $vehicle, [
                'client_id' => $vehicle->client_id,
                'registration_number' => $vehicle->registration_number,
            ]);
        });
    }
}
