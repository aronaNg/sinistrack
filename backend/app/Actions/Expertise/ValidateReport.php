<?php

namespace App\Actions\Expertise;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\NotificationType;
use App\Enums\ReportStatus;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\ExpertReport;
use App\Models\User;
use App\Notifications\ClaimNotification;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ValidateReport
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(ExpertReport $report, User $actor): ExpertReport
    {
        return DB::transaction(function () use ($report, $actor) {
            $report = ExpertReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->status !== ReportStatus::Submitted) {
                throw new ConflictHttpException('Seul un rapport soumis peut être validé.');
            }

            $claim = Claim::query()->lockForUpdate()->findOrFail($report->claim_id);

            if ($claim->status !== ClaimStatus::AwaitingValidation) {
                throw new ConflictHttpException('Le dossier doit être en attente de validation pour valider son rapport.');
            }

            if ($claim->reports()->where('status', ReportStatus::Validated->value)->exists()) {
                throw new ConflictHttpException('Un rapport est déjà validé pour ce dossier.');
            }

            $report->status = ReportStatus::Validated;
            $report->validated_by = $actor->id;
            $report->validated_at = now();

            try {
                $report->save();
            } catch (UniqueConstraintViolationException) {
                // Filet de sécurité : l'index unique garantit un seul rapport validé par dossier
                throw new ConflictHttpException('Un rapport est déjà validé pour ce dossier.');
            }

            Assignment::query()->whereKey($report->assignment_id)->update(['status' => AssignmentStatus::Completed->value]);

            $this->audit->record('report.validated', $report, null, ['claim_number' => $claim->claim_number], $actor);

            $report->loadMissing('expert.user');
            $report->expert->user->notify(ClaimNotification::for(
                NotificationType::ReportValidated,
                $claim,
                ['report_id' => $report->id],
            ));

            return $report;
        });
    }
}
