<?php

namespace App\Http\Requests\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        // v1 : on ne change pas son propre rôle, et le rôle expert ne s'attribue ni ne se retire
        $allowedRoles = ($this->user()->is($target) || $target->hasRole(UserRole::Expert))
            ? [$target->role]
            : array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role !== UserRole::Expert));

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'role' => ['required', Rule::enum(UserRole::class)->only($allowedRoles)],
        ];
    }
}
