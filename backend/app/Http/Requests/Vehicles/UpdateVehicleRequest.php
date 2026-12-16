<?php

namespace App\Http\Requests\Vehicles;

class UpdateVehicleRequest extends StoreVehicleRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('vehicle'));
    }

    protected function ignoredVehicleId(): ?int
    {
        return $this->route('vehicle')->id;
    }
}
