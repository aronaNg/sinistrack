<?php

namespace App\Http\Requests\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::enum(UserRole::class)],

            // Le profil expert est obligatoire pour un expert, interdit pour les autres rôles
            'expert' => ['required_if:role,expert', 'prohibited_unless:role,expert', 'array'],
            'expert.registration_number' => [
                'required_with:expert', 'string', 'max:100',
                Rule::unique('experts', 'registration_number'),
            ],
            'expert.specialization' => ['nullable', 'string', 'max:100'],
            'expert.phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
