<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Expert */
class ExpertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'registration_number' => $this->registration_number,
            'specialization' => $this->specialization,
            'phone' => $this->phone,
            'is_available' => $this->is_available,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'full_name' => $this->user->full_name,
                'email' => $this->user->email,
                'is_active' => $this->user->is_active,
            ]),
            'active_assignments_count' => $this->whenHas('active_assignments_count'),
        ];
    }
}
