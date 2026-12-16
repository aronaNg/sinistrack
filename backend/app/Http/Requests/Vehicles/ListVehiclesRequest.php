<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListVehiclesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Vehicle::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'integer'],
            'brand' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['registration_number', 'brand', 'model', 'year', 'mileage', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
