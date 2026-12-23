<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\User;

class AssignmentPolicy
{
    public function cancel(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager);
    }

    /** L'expert concerné, ou l'équipe de gestion, démarre l'expertise. */
    public function start(User $user, Assignment $assignment): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager)
            || ($user->hasRole(UserRole::Expert)
                && $user->expert !== null
                && $assignment->expert_id === $user->expert->id);
    }
}
