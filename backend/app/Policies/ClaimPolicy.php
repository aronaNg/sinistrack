<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;
use App\Enums\AssignmentStatus;
class ClaimPolicy
{
    /** Administrateur, gestionnaire et superviseur voient tous les dossiers. */
    private function isStaff(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager, UserRole::Supervisor);
    }

    /** Administrateur et gestionnaire traitent les dossiers. */
    private function isHandler(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager);
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager, UserRole::Supervisor, UserRole::Expert);
    }

    public function view(User $user, Claim $claim): bool
    {
        if ($this->isStaff($user)) {
            return true;
        }

        return $user->hasRole(UserRole::Expert)
            && Claim::query()->whereKey($claim->getKey())->visibleTo($user)->exists();
    }

    public function create(User $user): bool
    {
        return $this->isHandler($user);
    }

    public function update(User $user, Claim $claim): bool
    {
        return $this->isHandler($user);
    }

    public function changeStatus(User $user, Claim $claim): bool
    {
        return $this->isHandler($user);
    }

    public function archive(User $user, Claim $claim): bool
    {
        return $this->isHandler($user);
    }

    public function reassign(User $user, Claim $claim): bool
    {
        return $user->hasRole(UserRole::Admin);
    }

    public function viewHistory(User $user, Claim $claim): bool
    {
        return $this->isStaff($user);
    }

    public function viewInternalNotes(User $user, Claim $claim): bool
    {
        return $this->isStaff($user);
    }

    public function addNote(User $user, Claim $claim): bool
    {
        return $this->isHandler($user)
            || ($user->hasRole(UserRole::Expert) && $this->view($user, $claim));
    }

    public function assign(User $user, Claim $claim): bool
    {
        return $this->isHandler($user);
    }

    /** Seul l'expert dont l'affectation sur ce dossier est démarrée peut rédiger un rapport. */
    public function createReport(User $user, Claim $claim): bool
    {
        $expertId = $user->expert?->id;

        return $user->hasRole(UserRole::Expert)
            && $expertId !== null
            && $claim->assignments()
                ->where('expert_id', $expertId)
                ->where('status', AssignmentStatus::InProgress->value)
                ->exists();
    }
    public function uploadDocument(User $user, Claim $claim): bool
    {
        return $this->isHandler($user)
            || ($user->hasRole(UserRole::Expert) && $this->view($user, $claim));
    }
}
