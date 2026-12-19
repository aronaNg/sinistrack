<?php

namespace App\Http\Requests\Claims;

use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\IncidentType;
use App\Models\Claim;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListClaimsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Claim::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(ClaimStatus::class)],
            'insurer_id' => ['nullable', 'integer'],
            'manager_id' => ['nullable', 'integer'],
            'expert_id' => ['nullable', 'integer'],
            'incident_type' => ['nullable', Rule::enum(IncidentType::class)],
            'severity' => ['nullable', Rule::enum(ClaimSeverity::class)],
            'incident_from' => ['nullable', 'date'],
            'incident_to' => ['nullable', 'date', 'after_or_equal:incident_from'],
            'overdue' => ['nullable', 'boolean'],
            'archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in([
                'claim_number', 'incident_date', 'declaration_date', 'status', 'estimated_amount', 'due_at', 'created_at',
            ])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
