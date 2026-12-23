<?php

namespace App\Actions\Expertise;

use App\Actions\Claims\TransitionClaim;
use App\Enums\ClaimStatus;
use App\Enums\NotificationType;
use App\Enums\ReportStatus;
use App\Models\Claim;
use App\Models\ExpertReport;
use App\Models\User;
use App\Notifications\ClaimNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class SubmitReport
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(ExpertReport $report, User $actor): ExpertReport
    {
        return DB::transaction(function () use ($report, $actor) {
            $report = ExpertReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->status !== ReportStatus::Draft) {
                throw new ConflictHttpException('Seul un rapport en brouillon peut être soumis.');
            }

            // Un brouillon peut être incomplet, pas un rapport soumis
            Validator::make(
                $report->only(['findings', 'damage_description', 'repair_estimate', 'repair_duration_days']),
                [
                    'findings' => ['required', 'string'],
                    'damage_description' => ['required', 'string'],
                    'repair_estimate' => ['required', 'numeric', 'min:0'],
                    'repair_duration_days' => ['required', 'integer', 'min:1'],
                ],
            )->validate();

            $claim = Claim::query()->lockForUpdate()->findOrFail($report->claim_id);

            $this->transition->handle($claim, ClaimStatus::ReportSubmitted, $actor, null, manual: false);

            $report->status = ReportStatus::Submitted;
            $report->submitted_at = now();
            $report->save();

            $this->audit->record('report.submitted', $report, null, ['claim_number' => $claim->claim_number], $actor);

            User::find($claim->manager_id)?->notify(ClaimNotification::for(
                NotificationType::ReportSubmitted,
                $claim,
                ['report_id' => $report->id],
            ));

            return $report;
        });
    }
}
