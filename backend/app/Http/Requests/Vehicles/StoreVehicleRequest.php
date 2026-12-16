<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Vehicle::class);
    }

    /** Véhicule exclu du contrôle d'unicité (celui qu'on modifie). */
    protected function ignoredVehicleId(): ?int
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($plate = $this->input('registration_number'))) {
            $normalized['registration_number'] = $this->normalizePlate($plate);
        }

        if (is_string($vin = $this->input('vin'))) {
            $normalized['vin'] = Str::upper(preg_replace('/\s+/', '', $vin));
        }

        $this->merge($normalized);
    }

    /** « ab 123 cd », « AB123CD » et « AB-123-CD » donnent tous « AB-123-CD ». */
    private function normalizePlate(string $plate): string
    {
        $compact = preg_replace('/[\s-]+/', '', Str::upper($plate));

        if (preg_match('/^([A-Z]{2})(\d{3})([A-Z]{2})$/', $compact, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        return $compact;
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'registration_number' => [
                'required', 'string', 'regex:/^[A-Z0-9-]{4,20}$/',
                Rule::unique('vehicles', 'registration_number')->ignore($this->ignoredVehicleId()),
            ],
            'brand' => ['required', 'string', 'max:100'],
            'model' => ['required', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'between:1950,'.(now()->year + 1)],
            'vin' => [
                'nullable', 'string', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/',
                Rule::unique('vehicles', 'vin')->ignore($this->ignoredVehicleId()),
            ],
            'mileage' => ['nullable', 'integer', 'between:0,2000000'],
        ];
    }
}
