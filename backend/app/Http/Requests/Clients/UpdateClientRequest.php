<?php

namespace App\Http\Requests\Clients;

class UpdateClientRequest extends StoreClientRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('client'));
    }
}
