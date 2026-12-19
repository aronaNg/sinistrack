<?php

namespace App\Actions\Claims;

use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ArchiveClaim
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Claim $claim, User $actor, bool $archive): Claim
    {
        return DB::transaction(function () use ($claim, $actor, $archive) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($archive) {
                if (! $claim->status->isFinal()) {
                    throw new ConflictHttpException('Seul un dossier clôturé ou annulé peut être archivé.');
                }

                if ($claim->archived_at !== null) {
                    return $claim;
                }

                $claim->archived_at = now();
            } else {
                if ($claim->archived_at === null) {
                    return $claim;
                }

                $claim->archived_at = null;
            }

            $claim->save();

            $this->audit->record(
                $archive ? 'claim.archived' : 'claim.unarchived',
                $claim,
                null,
                ['claim_number' => $claim->claim_number],
                $actor,
            );

            return $claim;
        });
    }
}
