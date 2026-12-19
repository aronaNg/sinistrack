<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\Expert;
use App\Models\User;

trait SignsIn
{
    protected function signIn(UserRole $role): User
    {
        $user = User::factory()->state(['role' => $role])->create();
        $this->actingAs($user);

        return $user;
    }

    /** Connecte un utilisateur expert, avec son profil professionnel. */
    protected function signInAsExpert(): Expert
    {
        $expert = Expert::factory()->create();
        $this->actingAs($expert->user);

        return $expert;
    }
}
