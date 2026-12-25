<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClaimDocument;
use App\Models\User;

class ClaimDocumentPolicy
{
    /** Lire ou télécharger un document suppose de pouvoir voir son dossier. */
    public function view(User $user, ClaimDocument $document): bool
    {
        return $user->can('view', $document->claim);
    }

    /** L'équipe de gestion supprime tout ; un expert uniquement ses propres dépôts. */
    public function delete(User $user, ClaimDocument $document): bool
    {
        if ($user->hasRole(UserRole::Admin, UserRole::Manager)) {
            return true;
        }

        return $user->hasRole(UserRole::Expert)
            && $document->uploaded_by === $user->id
            && $user->can('view', $document->claim);
    }
}