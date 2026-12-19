<?php

namespace App\Actions\Claims;

use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UpdateClaim
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(Claim $claim, array $data, User $actor): Claim
    {
        return DB::transaction(function () use ($claim, $data, $actor) {
            $claim = Claim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($claim->status->isFinal()) {
                throw new ConflictHttpException('Un dossier clôturé ou annulé ne peut plus être modifié.');
            }

            // Évite de marquer comme modifié un montant resté identique (« 1800 » contre « 1800.00 »)
            if (isset($data['estimated_amount'])) {
                $data['estimated_amount'] = number_format((float) $data['estimated_amount'], 2, '.', '');
            }

            $claim->fill($data);
            $changes = $claim->getDirty();

            if ($changes !== []) {
                $claim->save();

                // Seuls les noms des champs sont journalisés : la description peut contenir des données personnelles
                $this->audit->record('claim.updated', $claim, null, [
                    'claim_number' => $claim->claim_number,
                    'changed_fields' => array_keys($changes),
                ], $actor);
            }

            return $claim;
        });
    }
}
