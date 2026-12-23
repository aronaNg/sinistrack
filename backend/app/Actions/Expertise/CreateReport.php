<?php

namespace App\Actions\Expertise;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\ReportStatus;
use App\Models\Claim;
use App\Models\ExpertReport;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CreateReport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées (brouillon, éventuellement incomplet) */
    public function handle(Claim $claim, array $data, User $actor): ExpertReport
    {
        return DB::transaction(function () use ($claim, $data, $actor) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($claim->status !== ClaimStatus::ExpertiseInProgress) {
                throw new ConflictHttpException("Un rapport ne peut être créé que pour un dossier dont l'expertise est en cours.");
            }

            $assignment = $claim->assignments()
                ->where('expert_id', $actor->expert?->id)
                ->where('status', AssignmentStatus::InProgress->value)
                ->first()
                ?? throw new ConflictHttpException('Aucune affectation en cours pour cet expert sur ce dossier.');

            $hasOpenReport = $claim->reports()
                ->whereIn('status', [ReportStatus::Draft->value, ReportStatus::Submitted->value, ReportStatus::Rejected->value])
                ->exists();

            if ($hasOpenReport) {
                throw new ConflictHttpException('Un rapport est déjà en cours pour ce dossier.');
            }

            $report = new ExpertReport(array_merge($data, [
                'claim_id' => $claim->id,
                'expert_id' => $assignment->expert_id,
                'assignment_id' => $assignment->id,
            ]));
            $report->status = ReportStatus::Draft;
            $report->save();

            $this->audit->record('report.created', $report, null, ['claim_number' => $claim->claim_number], $actor);

            return $report;
        });
    }
}
