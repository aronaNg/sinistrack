<?php

namespace App\Http\Requests\Expertise;

use Illuminate\Foundation\Http\FormRequest;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('createReport', $this->route('claim'));
    }

    public function rules(): array
    {
        return [
            'findings' => ['nullable', 'string', 'max:10000'],
            'damage_description' => ['nullable', 'string', 'max:10000'],
            'repair_estimate' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
            'repair_duration_days' => ['nullable', 'integer', 'between:1,1000'],
            'recommendations' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
