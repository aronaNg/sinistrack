<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ExpertReport */
class ExpertReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_id' => $this->claim_id,
            'assignment_id' => $this->assignment_id,
            'status' => $this->status->value,
            'findings' => $this->findings,
            'damage_description' => $this->damage_description,
            'repair_estimate' => $this->repair_estimate,
            'repair_duration_days' => $this->repair_duration_days,
            'recommendations' => $this->recommendations,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'validated_at' => $this->validated_at?->toIso8601String(),
            'expert' => $this->whenLoaded('expert', fn () => [
                'id' => $this->expert->id,
                'full_name' => $this->expert->user?->full_name,
            ]),
            'validated_by' => $this->whenLoaded('validator', fn () => $this->validator ? [
                'id' => $this->validator->id,
                'full_name' => $this->validator->full_name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
