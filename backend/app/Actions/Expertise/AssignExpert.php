<?php

namespace App\Actions\Expertise;

use App\Actions\Claims\TransitionClaim;
use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\NotificationType;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\User;
use App\Notifications\ClaimNotification;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AssignExpert
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Claim $claim, Expert $expert, CarbonInterface $scheduledAt, ?string $notes, User $actor): Assignment
    {
        return DB::transaction(function () use ($claim, $expert, $scheduledAt, $notes, $actor) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($claim->status !== ClaimStatus::AwaitingExpertise) {
                throw new ConflictHttpException("Un expert ne peut être affecté qu'à un dossier en attente d'expertise.");
            }

            $expert->loadMissing('user');

            if (! $expert->is_available || ! $expert->user->is_active) {
                throw ValidationException::withMessages(['expert_id' => ["Cet expert n'est pas disponible."]]);
            }

            $assignment = $claim->assignments()->create([
                'expert_id' => $expert->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'scheduled_at' => $scheduledAt,
                'status' => AssignmentStatus::Planned,
                'notes' => $notes,
            ]);

            $this->transition->handle($claim, ClaimStatus::ExpertiseScheduled, $actor, null, manual: false);

            $this->audit->record('assignment.created', $assignment, null, [
                'claim_number' => $claim->claim_number,
                'expert_id' => $expert->id,
            ], $actor);

            $expert->user->notify(ClaimNotification::for(
                NotificationType::ExpertAssigned,
                $claim,
                ['assignment_id' => $assignment->id],
            ));

            return $assignment;
        });
    }
}
