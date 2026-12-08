<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_user_per_role_and_three_experts(): void
    {
        $this->seed();

        foreach (UserRole::cases() as $role) {
            $this->assertTrue(User::where('role', $role)->exists(), "Aucun utilisateur {$role->value}");
        }

        $this->assertSame(3, Expert::count());
        $this->assertSame(3, User::where('role', UserRole::Expert)->count());
    }

    public function test_expert_belongs_to_an_expert_user(): void
    {
        $expert = Expert::factory()->create();

        $this->assertSame(UserRole::Expert, $expert->user->role);
        $this->assertTrue($expert->user->expert->is($expert));
    }
}
