<?php

namespace App\Actions\Expertise;

use App\Actions\Claims\TransitionClaim;
use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\NotificationType;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\User;
use App\Notifications\ClaimNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CancelAssignment
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Assignment $assignment, User $actor, ?string $reason = null): Assignment
    {
        return DB::transaction(function () use ($assignment, $actor, $reason) {
            $assignment = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);

            if ($assignment->status !== AssignmentStatus::Planned) {
                throw new ConflictHttpException('Seule une affectation planifiée peut être annulée.');
            }

            $claim = Claim::query()->lockForUpdate()->findOrFail($assignment->claim_id);

            $assignment->status = AssignmentStatus::Cancelled;
            $assignment->save();

            $this->transition->handle(
                $claim,
                ClaimStatus::AwaitingExpertise,
                $actor,
                $reason ?? 'Affectation annulée.',
                manual: false,
            );

            $this->audit->record('assignment.cancelled', $assignment, null, ['claim_number' => $claim->claim_number], $actor);

            $assignment->loadMissing('expert.user');
            $assignment->expert->user->notify(ClaimNotification::for(
                NotificationType::AssignmentCancelled,
                $claim,
                ['assignment_id' => $assignment->id],
            ));

            return $assignment;
        });
    }
}
