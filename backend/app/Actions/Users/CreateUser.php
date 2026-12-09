<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data Données validées */
    public function handle(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User(Arr::only($data, ['first_name', 'last_name', 'email', 'password']));
            $user->role = UserRole::from($data['role']);
            $user->is_active = true;
            $user->save();

            if ($user->role === UserRole::Expert) {
                $user->expert()->create($data['expert']);
            }

            $this->audit->record('user.created', $user, null, Arr::only(
                $user->getAttributes(),
                ['first_name', 'last_name', 'email', 'role'],
            ));

            return $user->load('expert');
        });
    }
}
