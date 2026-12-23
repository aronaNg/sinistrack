<?php

namespace App\Http\Requests\Expertise;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('claim'));
    }

    public function rules(): array
    {
        return [
            'expert_id' => ['required', 'integer', Rule::exists('experts', 'id')],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
