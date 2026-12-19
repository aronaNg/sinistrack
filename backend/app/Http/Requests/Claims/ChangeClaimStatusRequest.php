<?php

namespace App\Http\Requests\Claims;

use App\Enums\ClaimStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeClaimStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('claim'));
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ClaimStatus::class)],
            // L'annulation doit être justifiée
            'reason' => [
                Rule::requiredIf(fn () => $this->input('status') === ClaimStatus::Cancelled->value),
                'nullable', 'string', 'max:1000',
            ],
        ];
    }
}
