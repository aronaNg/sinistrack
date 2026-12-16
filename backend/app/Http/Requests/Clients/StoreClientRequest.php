<?php

namespace App\Http\Requests\Clients;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Client::class);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (is_string($email = $this->input('email'))) {
            $normalized['email'] = Str::lower($email);
        }

        if (is_string($postalCode = $this->input('postal_code'))) {
            $normalized['postal_code'] = Str::upper($postalCode);
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+().\s-]{6,30}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'regex:/^[A-Z0-9 -]{3,15}$/'],
            'city' => ['nullable', 'string', 'max:100'],
        ];
    }
}
