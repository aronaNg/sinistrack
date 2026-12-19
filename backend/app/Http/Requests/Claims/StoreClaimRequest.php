<?php

namespace App\Http\Requests\Claims;

use App\Enums\ClaimSeverity;
use App\Enums\IncidentType;
use App\Models\Claim;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Claim::class);
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            // Le véhicule doit appartenir au client du sinistre
            'vehicle_id' => [
                'required', 'integer',
                Rule::exists('vehicles', 'id')
                    ->where('client_id', $this->input('client_id'))
                    ->whereNull('deleted_at'),
            ],
            'insurer_id' => ['required', 'integer', Rule::exists('insurers', 'id')],
            'policy_number' => ['nullable', 'string', 'max:50'],
            'incident_date' => ['required', 'date', 'before_or_equal:now'],
            'incident_location' => ['required', 'string', 'max:255'],
            'incident_type' => ['required', Rule::enum(IncidentType::class)],
            'severity' => ['required', Rule::enum(ClaimSeverity::class)],
            'description' => ['required', 'string', 'max:5000'],
            'estimated_amount' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
            'due_at' => ['nullable', 'date', 'after_or_equal:incident_date'],
        ];
    }
}
