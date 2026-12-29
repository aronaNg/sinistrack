<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class InsurerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager, UserRole::Supervisor);
    }
}