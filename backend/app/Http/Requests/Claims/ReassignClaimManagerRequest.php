<?php

namespace App\Http\Requests\Claims;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReassignClaimManagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reassign', $this->route('claim'));
    }

    public function rules(): array
    {
        return [
            'manager_id' => [
                'required', 'integer',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Manager->value)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
        ];
    }
}
