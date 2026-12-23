<?php

namespace Tests\Concerns;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\ReportStatus;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\ExpertReport;

trait BuildsExpertiseData
{
    /** @return array{Claim, Expert, Assignment} */
    protected function claimWithAssignment(ClaimStatus $claimStatus, AssignmentStatus $assignmentStatus, ?Expert $expert = null): array
    {
        $expert ??= Expert::factory()->create();
        $claim = Claim::factory()->create(['status' => $claimStatus]);
        $assignment = Assignment::factory()->create([
            'claim_id' => $claim->id,
            'expert_id' => $expert->id,
            'status' => $assignmentStatus,
        ]);

        return [$claim, $expert, $assignment];
    }

    /**
     * @param  array<string, mixed>  $reportOverrides
     * @return array{Claim, Expert, Assignment, ExpertReport}
     */
    protected function claimWithReport(ClaimStatus $claimStatus, ReportStatus $reportStatus, array $reportOverrides = []): array
    {
        [$claim, $expert, $assignment] = $this->claimWithAssignment($claimStatus, AssignmentStatus::InProgress);

        $report = ExpertReport::factory()->create(array_merge([
            'claim_id' => $claim->id,
            'expert_id' => $expert->id,
            'assignment_id' => $assignment->id,
            'status' => $reportStatus,
        ], $reportOverrides));

        return [$claim, $expert, $assignment, $report];
    }
}
