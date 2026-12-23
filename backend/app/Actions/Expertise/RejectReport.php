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
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RejectReport
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(ExpertReport $report, string $reason, User $actor): ExpertReport
    {
        return DB::transaction(function () use ($report, $reason, $actor) {
            $report = ExpertReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->status !== ReportStatus::Submitted) {
                throw new ConflictHttpException('Seul un rapport soumis peut être rejeté.');
            }

            $claim = Claim::query()->lockForUpdate()->findOrFail($report->claim_id);

            if ($claim->status !== ClaimStatus::AwaitingValidation) {
                throw new ConflictHttpException('Le dossier doit être en attente de validation pour rejeter son rapport.');
            }

            $report->status = ReportStatus::Rejected;
            $report->rejection_reason = $reason;
            $report->save();

            $this->transition->handle($claim, ClaimStatus::Rejected, $actor, $reason, manual: false);

            $this->audit->record('report.rejected', $report, null, ['claim_number' => $claim->claim_number], $actor);

            $report->loadMissing('expert.user');
            $report->expert->user->notify(ClaimNotification::for(
                NotificationType::ReportRejected,
                $claim,
                ['report_id' => $report->id],
            ));

            return $report;
        });
    }
}
