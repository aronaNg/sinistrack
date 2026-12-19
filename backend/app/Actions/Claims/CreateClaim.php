<?php

namespace App\Actions\Claims;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NumberGenerator;
use Illuminate\Support\Facades\DB;

class CreateClaim
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(array $data, User $actor): Claim
    {
        return DB::transaction(function () use ($data, $actor) {
            $year = now()->year;

            $claim = new Claim($data);
            $claim->claim_number = sprintf('CLM-%d-%06d', $year, $this->numbers->next('claim', (string) $year));
            $claim->manager_id = $actor->id;
            $claim->declaration_date = now();
            $claim->status = ClaimStatus::Declared;
            $claim->save();

            $claim->statusHistories()->create([
                'changed_by' => $actor->id,
                'previous_status' => null,
                'new_status' => ClaimStatus::Declared,
            ]);

            $this->audit->record('claim.created', $claim, null, ['claim_number' => $claim->claim_number], $actor);

            return $claim;
        });
    }
}
