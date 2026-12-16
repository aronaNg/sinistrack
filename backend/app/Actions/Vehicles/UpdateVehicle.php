<?php

namespace App\Actions\Vehicles;

use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateVehicle
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées (un changement de client_id = transfert de propriété) */
    public function handle(Vehicle $vehicle, array $data): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $data) {
            $vehicle->fill($data);
            $changes = $vehicle->getDirty();

            if ($changes !== []) {
                $old = Arr::only($vehicle->getRawOriginal(), array_keys($changes));
                $vehicle->save();

                $this->audit->record('vehicle.updated', $vehicle, $old, $changes);
            }

            return $vehicle;
        });
    }
}
