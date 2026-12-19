<?php

namespace App\Actions\Claims;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimNote;
use App\Models\User;

class AddClaimNote
{
    /** Un expert ne peut écrire que des notes visibles par tous : le caractère interne est réservé au staff. */
    public function handle(Claim $claim, User $author, string $content, bool $internal): ClaimNote
    {
        $canWriteInternal = $author->hasRole(UserRole::Admin, UserRole::Manager);

        return $claim->notes()->create([
            'user_id' => $author->id,
            'content' => $content,
            'is_internal' => $canWriteInternal ? $internal : false,
        ]);
    }
}
