<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class SetUserActiveStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $user, bool $isActive): User
    {
        return DB::transaction(function () use ($user, $isActive) {
            if ($user->is_active === $isActive) {
                return $user;
            }

            $user->is_active = $isActive;
            $user->save();

            if (! $isActive) {
                // Un compte désactivé perd aussi ses éventuels jetons d'API
                $user->tokens()->delete();
            }

            $this->audit->record(
                'user.status_changed',
                $user,
                ['is_active' => ! $isActive],
                ['is_active' => $isActive],
            );

            return $user;
        });
    }
}
