<?php

namespace App\Actions\Documents;

use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DeleteDocument
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Suppression logique : le fichier reste sur le disque (conservation et traçabilité). */
    public function handle(ClaimDocument $document, User $actor): void
    {
        DB::transaction(function () use ($document, $actor) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($document->claim_id);

            if ($claim->status->isFinal()) {
                throw new ConflictHttpException('Les documents d\'un dossier clôturé ou annulé ne peuvent plus être supprimés.');
            }

            $document->delete();

            $this->audit->record('document.deleted', $document, null, [
                'claim_number' => $claim->claim_number,
                'category' => $document->category->value,
            ], $actor);
        });
    }
}