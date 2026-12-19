<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ClaimStatusHistory */
class ClaimStatusHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'previous_status' => $this->previous_status
                ? ['value' => $this->previous_status->value, 'label' => $this->previous_status->label()]
                : null,
            'new_status' => ['value' => $this->new_status->value, 'label' => $this->new_status->label()],
            'reason' => $this->reason,
            'author' => $this->whenLoaded('author', fn () => [
                'id' => $this->author->id,
                'full_name' => $this->author->full_name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
