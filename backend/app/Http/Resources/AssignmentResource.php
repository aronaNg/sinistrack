<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Assignment */
class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_id' => $this->claim_id,
            'status' => $this->status->value,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'notes' => $this->notes,
            'expert' => $this->whenLoaded('expert', fn () => [
                'id' => $this->expert->id,
                'registration_number' => $this->expert->registration_number,
                'specialization' => $this->expert->specialization,
                'full_name' => $this->expert->user?->full_name,
            ]),
            'assigned_by' => $this->whenLoaded('assigner', fn () => [
                'id' => $this->assigner->id,
                'full_name' => $this->assigner->full_name,
            ]),
        ];
    }
}
