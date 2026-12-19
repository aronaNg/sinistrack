<?php

namespace App\Http\Requests\Claims;

use Illuminate\Support\Arr;

class UpdateClaimRequest extends StoreClaimRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('claim'));
    }

    public function rules(): array
    {
        return Arr::except(parent::rules(), ['client_id', 'vehicle_id']);
    }
}
