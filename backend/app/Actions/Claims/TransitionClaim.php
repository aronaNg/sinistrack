<?php

namespace App\Actions\Claims;

use App\Enums\ClaimStatus;
use App\Enums\ReportStatus;
use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionClaim
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  bool  $manual  true pour une demande directe de l'API, false pour une transition
     *                        déclenchée par le processus d'expertise (affectation, rapport…)
     */
    public function handle(Claim $claim, ClaimStatus $target, User $actor, ?string $reason = null, bool $manual = true): Claim
    {
        return DB::transaction(function () use ($claim, $target, $actor, $reason, $manual) {
            // Verrou : deux changements de statut simultanés ne peuvent pas se croiser
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);
            $current = $claim->status;

            if (! $current->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => ["La transition « {$current->label()} » vers « {$target->label()} » n'est pas autorisée."],
                ]);
            }

            if ($manual && ! in_array($target, $current->manualTransitions(), true)) {
                throw ValidationException::withMessages([
                    'status' => ["La transition vers « {$target->label()} » est effectuée par le processus d'expertise et ne peut pas être demandée directement."],
                ]);
            }

            if ($target === ClaimStatus::Closed
                && ! $claim->reports()->where('status', ReportStatus::Validated->value)->exists()) {
                throw ValidationException::withMessages([
                    'status' => ["Un dossier ne peut être clôturé qu'avec un rapport d'expertise validé."],
                ]);
            }

            $claim->status = $target;

            if ($target === ClaimStatus::Closed) {
                $claim->closed_at = now();
            }

            $claim->save();

            $claim->statusHistories()->create([
                'changed_by' => $actor->id,
                'previous_status' => $current,
                'new_status' => $target,
                'reason' => $reason,
            ]);

            $this->audit->record(
                'claim.status_changed',
                $claim,
                ['status' => $current->value],
                ['status' => $target->value],
                $actor,
            );

            return $claim;
        });
    }
}
