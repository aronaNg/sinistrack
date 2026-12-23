<?php

namespace App\Actions\Expertise;

use App\Actions\Claims\TransitionClaim;
use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class StartExpertise
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Assignment $assignment, User $actor): Assignment
    {
        return DB::transaction(function () use ($assignment, $actor) {
            $assignment = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);

            if ($assignment->status !== AssignmentStatus::Planned) {
                throw new ConflictHttpException('Seule une affectation planifiée peut être démarrée.');
            }

            $claim = Claim::query()->lockForUpdate()->findOrFail($assignment->claim_id);

            $assignment->status = AssignmentStatus::InProgress;
            $assignment->save();

            $this->transition->handle($claim, ClaimStatus::ExpertiseInProgress, $actor, null, manual: false);

            $this->audit->record('assignment.started', $assignment, null, ['claim_number' => $claim->claim_number], $actor);

            return $assignment;
        });
    }
}
