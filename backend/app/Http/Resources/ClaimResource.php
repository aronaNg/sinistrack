<?php

namespace App\Http\Resources;

use App\Enums\ClaimStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Claim */
class ClaimResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_number' => $this->claim_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'available_transitions' => $this->availableTransitions($request),
            'insurer' => $this->whenLoaded('insurer', fn () => [
                'id' => $this->insurer->id,
                'name' => $this->insurer->name,
                'code' => $this->insurer->code,
            ]),
            'client' => $this->whenLoaded('client', fn () => [
                'id' => $this->client->id,
                'client_number' => $this->client->client_number,
                'full_name' => $this->client->full_name,
                'phone' => $this->client->phone,
            ]),
            'vehicle' => $this->whenLoaded('vehicle', fn () => [
                'id' => $this->vehicle->id,
                'registration_number' => $this->vehicle->registration_number,
                'brand' => $this->vehicle->brand,
                'model' => $this->vehicle->model,
                'year' => $this->vehicle->year,
            ]),
            'manager' => $this->whenLoaded('manager', fn () => [
                'id' => $this->manager->id,
                'full_name' => $this->manager->full_name,
            ]),
            'policy_number' => $this->policy_number,
            'incident_date' => $this->incident_date?->toIso8601String(),
            'declaration_date' => $this->declaration_date?->toIso8601String(),
            'incident_location' => $this->incident_location,
            'incident_type' => $this->incident_type->value,
            'severity' => $this->severity->value,
            'description' => $this->description,
            'estimated_amount' => $this->estimated_amount,
            'due_at' => $this->due_at?->toIso8601String(),
            'is_overdue' => $this->is_overdue,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Transitions que l'utilisateur connecté peut demander (pour griser les boutons côté interface).
     * Le contrôle réel reste fait par le backend.
     *
     * @return list<array{status: string, label: string}>
     */
    private function availableTransitions(Request $request): array
    {
        $user = $request->user();

        if (! $user || ! $user->can('changeStatus', $this->resource)) {
            return [];
        }

        return array_map(
            fn (ClaimStatus $status) => ['status' => $status->value, 'label' => $status->label()],
            $this->status->manualTransitions(),
        );
    }
}
