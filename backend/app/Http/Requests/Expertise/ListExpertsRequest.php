<?php

namespace App\Http\Requests\Expertise;

use App\Models\Expert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListExpertsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Expert::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'is_available' => ['nullable', 'boolean'],
            'specialization' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['last_name', 'registration_number', 'specialization'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
