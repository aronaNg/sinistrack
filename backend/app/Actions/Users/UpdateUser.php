<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $user->fill(Arr::only($data, ['first_name', 'last_name', 'email']));
            $user->role = UserRole::from($data['role']);

            $changes = $user->getDirty();

            if ($changes !== []) {
                $old = Arr::only($user->getRawOriginal(), array_keys($changes));
                $user->save();
                $this->audit->record('user.updated', $user, $old, $changes);
            }

            return $user;
        });
    }
}
