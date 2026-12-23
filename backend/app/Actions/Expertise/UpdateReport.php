<?php

namespace App\Actions\Expertise;

use App\Actions\Claims\TransitionClaim;
use App\Enums\ClaimStatus;
use App\Enums\ReportStatus;
use App\Models\Claim;
use App\Models\ExpertReport;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UpdateReport
{
    public function __construct(
        private readonly TransitionClaim $transition,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(ExpertReport $report, array $data, User $actor): ExpertReport
    {
        return DB::transaction(function () use ($report, $data, $actor) {
            $report = ExpertReport::query()->lockForUpdate()->findOrFail($report->id);

            if (! in_array($report->status, [ReportStatus::Draft, ReportStatus::Rejected], true)) {
                throw new ConflictHttpException('Un rapport soumis ou validé ne peut plus être modifié.');
            }

            $claim = Claim::query()->findOrFail($report->claim_id);

            // Corriger un rapport rejeté rouvre l'expertise : le rapport redevient un brouillon
            if ($report->status === ReportStatus::Rejected) {
                $this->transition->handle(
                    $claim,
                    ClaimStatus::ExpertiseInProgress,
                    $actor,
                    "Correction du rapport par l'expert.",
                    manual: false,
                );
                $report->status = ReportStatus::Draft;
            }

            // Évite de marquer comme modifiée une estimation restée identique (« 1800 » contre « 1800.00 »)
            if (isset($data['repair_estimate'])) {
                $data['repair_estimate'] = number_format((float) $data['repair_estimate'], 2, '.', '');
            }

            $report->fill($data);
            $changes = $report->getDirty();

            if ($changes !== []) {
                $report->save();

                // Seuls les noms des champs sont journalisés : un rapport décrit des dommages et des constats
                $this->audit->record('report.updated', $report, null, [
                    'claim_number' => $claim->claim_number,
                    'changed_fields' => array_keys($changes),
                ], $actor);
            }

            return $report;
        });
    }
}
