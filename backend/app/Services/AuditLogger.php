<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $old  Anciennes valeurs (jamais de mot de passe ni de secret)
     * @param  array<string, mixed>|null  $new  Nouvelles valeurs
     * @param  Model|null  $actor  Auteur de l'action ; à défaut, l'utilisateur connecté
     */
    public function record(
        string $action,
        Model $entity,
        ?array $old = null,
        ?array $new = null,
        ?Model $actor = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $actor?->getKey() ?? Auth::id(),
            'action' => $action,
            'entity_type' => $entity->getMorphClass(),
            'entity_id' => $entity->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
        ]);
    }
}