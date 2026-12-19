<?php

namespace App\Actions\Claims;

use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReassignClaimManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Claim $claim, int $managerId, User $actor): Claim
    {
        return DB::transaction(function () use ($claim, $managerId, $actor) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($claim->status->isFinal()) {
                throw new ConflictHttpException('Le gestionnaire d\'un dossier clôturé ou annulé ne peut plus être changé.');
            }

            if ($claim->manager_id === $managerId) {
                return $claim;
            }

            $previous = $claim->manager_id;
            $claim->manager_id = $managerId;
            $claim->save();

            $this->audit->record('claim.manager_changed', $claim, ['manager_id' => $previous], ['manager_id' => $managerId], $actor);

            return $claim;
        });
    }
}
