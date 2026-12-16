<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\User;

trait SignsIn
{
    protected function signIn(UserRole $role): User
    {
        $user = User::factory()->state(['role' => $role])->create();
        $this->actingAs($user);

        return $user;
    }
}
