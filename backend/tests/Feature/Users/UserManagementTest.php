<?php

namespace Tests\Feature\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{UserRole}> */
    public static function nonAdminRoles(): array
    {
        return [
            'gestionnaire' => [UserRole::Manager],
            'expert' => [UserRole::Expert],
            'superviseur' => [UserRole::Supervisor],
        ];
    }

    private function signIn(UserRole $role): User
    {
        $user = User::factory()->state(['role' => $role])->create();
        $this->actingAs($user);

        return $user;
    }

    private function newUserPayload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Camille',
            'last_name' => 'Durand',
            'email' => 'camille.durand@example.test',
            'password' => 'Str0ngPassword-2026',
            'role' => 'manager',
        ], $overrides);
    }

    // --- Autorisations ---

    public function test_guest_cannot_list_users(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_list_users(UserRole $role): void
    {
        $this->signIn($role);

        $this->getJson('/api/v1/users')->assertForbidden();
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_create_users(UserRole $role): void
    {
        $this->signIn($role);

        $this->postJson('/api/v1/users', $this->newUserPayload())->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'camille.durand@example.test']);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_change_a_user_status(UserRole $role): void
    {
        $this->signIn($role);
        $target = User::factory()->create();

        $this->patchJson("/api/v1/users/{$target->id}/status", ['is_active' => false])->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
    }

    // --- Liste ---

    public function test_admin_can_list_users_with_filter_and_pagination(): void
    {
        $this->signIn(UserRole::Admin);
        User::factory()->manager()->count(3)->create();
        User::factory()->supervisor()->count(2)->create();

        $this->getJson('/api/v1/users?role=manager&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);
    }

    // --- Création ---

    public function test_admin_can_create_a_manager(): void
    {
        $admin = $this->signIn(UserRole::Admin);

        $this->postJson('/api/v1/users', $this->newUserPayload())
            ->assertCreated()
            ->assertJsonPath('data.role', 'manager')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', ['email' => 'camille.durand@example.test', 'role' => 'manager']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'user_id' => $admin->id]);
    }

    public function test_creating_an_expert_creates_the_expert_profile(): void
    {
        $this->signIn(UserRole::Admin);

        $this->postJson('/api/v1/users', $this->newUserPayload([
            'role' => 'expert',
            'expert' => ['registration_number' => 'EXP-123456', 'specialization' => 'Carrosserie'],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.expert.registration_number', 'EXP-123456');

        $this->assertDatabaseHas('experts', ['registration_number' => 'EXP-123456']);
    }

    public function test_expert_profile_requires_a_registration_number(): void
    {
        $this->signIn(UserRole::Admin);

        $this->postJson('/api/v1/users', $this->newUserPayload([
            'role' => 'expert',
            'expert' => ['specialization' => 'Carrosserie'],
        ]))->assertJsonValidationErrors('expert.registration_number');
    }

    public function test_expert_profile_is_refused_for_other_roles(): void
    {
        $this->signIn(UserRole::Admin);

        $this->postJson('/api/v1/users', $this->newUserPayload([
            'expert' => ['registration_number' => 'EXP-999999'],
        ]))->assertJsonValidationErrors('expert');
    }

    public function test_weak_password_is_refused(): void
    {
        $this->signIn(UserRole::Admin);

        $this->postJson('/api/v1/users', $this->newUserPayload(['password' => 'short']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_duplicate_email_is_refused(): void
    {
        $this->signIn(UserRole::Admin);
        User::factory()->create(['email' => 'camille.durand@example.test']);

        $this->postJson('/api/v1/users', $this->newUserPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    // --- Modification ---

    public function test_admin_can_update_a_user(): void
    {
        $admin = $this->signIn(UserRole::Admin);
        $target = User::factory()->manager()->create();

        $this->putJson("/api/v1/users/{$target->id}", [
            'first_name' => 'Nouveau',
            'last_name' => 'Nom',
            'email' => 'nouveau.nom@example.test',
            'role' => 'supervisor',
        ])->assertOk()->assertJsonPath('data.role', 'supervisor');

        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => 'supervisor', 'last_name' => 'Nom']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'user_id' => $admin->id, 'entity_id' => $target->id]);
    }

    public function test_admin_cannot_change_their_own_role(): void
    {
        $admin = $this->signIn(UserRole::Admin);

        $this->putJson("/api/v1/users/{$admin->id}", [
            'first_name' => $admin->first_name,
            'last_name' => $admin->last_name,
            'email' => $admin->email,
            'role' => 'manager',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
    }

    public function test_expert_role_cannot_be_assigned_through_an_update(): void
    {
        $this->signIn(UserRole::Admin);
        $target = User::factory()->manager()->create();

        $this->putJson("/api/v1/users/{$target->id}", [
            'first_name' => $target->first_name,
            'last_name' => $target->last_name,
            'email' => $target->email,
            'role' => 'expert',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    // --- Statut ---

    public function test_admin_can_deactivate_a_user_and_tokens_are_revoked(): void
    {
        $this->signIn(UserRole::Admin);
        $target = User::factory()->create();
        $target->createToken('integration');

        $this->patchJson("/api/v1/users/{$target->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', ['id' => $target->id, 'is_active' => false]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->signIn(UserRole::Admin);

        $this->patchJson("/api/v1/users/{$admin->id}/status", ['is_active' => false])->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }
}
