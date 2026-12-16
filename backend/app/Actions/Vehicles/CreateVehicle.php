<?php

namespace App\Actions\Vehicles;

use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CreateVehicle
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(array $data): Vehicle
    {
        return DB::transaction(function () use ($data) {
            $vehicle = Vehicle::create($data);

            $this->audit->record('vehicle.created', $vehicle, null, [
                'client_id' => $vehicle->client_id,
                'registration_number' => $vehicle->registration_number,
            ]);

            return $vehicle;
        });
    }
}
