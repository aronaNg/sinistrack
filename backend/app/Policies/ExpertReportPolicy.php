<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ExpertReport;
use App\Models\User;

class ExpertReportPolicy
{
    private function isOwner(User $user, ExpertReport $report): bool
    {
        return $user->hasRole(UserRole::Expert)
            && $user->expert !== null
            && $report->expert_id === $user->expert->id;
    }

    public function view(User $user, ExpertReport $report): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager, UserRole::Supervisor)
            || $this->isOwner($user, $report);
    }

    public function update(User $user, ExpertReport $report): bool
    {
        return $this->isOwner($user, $report);
    }

    public function submit(User $user, ExpertReport $report): bool
    {
        return $this->isOwner($user, $report);
    }

    /** Un expert ne valide jamais son propre rapport : seule l'équipe de gestion le peut. */
    public function validate(User $user, ExpertReport $report): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager);
    }

    public function reject(User $user, ExpertReport $report): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Manager);
    }
}
