<?php

namespace Tests\Feature\Expertise;

use App\Enums\AssignmentStatus;
use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ExpertTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function staffRoles(): array
    {
        return ['admin' => [UserRole::Admin], 'gestionnaire' => [UserRole::Manager], 'superviseur' => [UserRole::Supervisor]];
    }

    public function test_guest_cannot_list_experts(): void
    {
        $this->getJson('/api/v1/experts')->assertUnauthorized();
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_list_experts(UserRole $role): void
    {
        $this->signIn($role);
        Expert::factory()->count(3)->create();

        $this->getJson('/api/v1/experts')->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function test_experts_cannot_list_experts(): void
    {
        $this->signInAsExpert();

        $this->getJson('/api/v1/experts')->assertForbidden();
    }

    public function test_search_matches_name_and_registration_number(): void
    {
        $this->signIn(UserRole::Manager);
        $target = Expert::factory()
            ->for(User::factory()->expert()->state(['last_name' => 'Zimmermann']), 'user')
            ->create(['registration_number' => 'EXP-111111']);
        Expert::factory()->count(2)->create();

        $this->getJson('/api/v1/experts?search=zimmermann')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/v1/experts?search=111111')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
    }

    public function test_list_can_be_filtered_by_availability(): void
    {
        $this->signIn(UserRole::Manager);
        Expert::factory()->count(2)->create(['is_available' => true]);
        Expert::factory()->create(['is_available' => false]);

        $this->getJson('/api/v1/experts?is_available=0')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/experts?is_available=1')->assertJsonPath('meta.total', 2);
    }

    public function test_list_is_sorted_by_last_name(): void
    {
        $this->signIn(UserRole::Manager);
        Expert::factory()->for(User::factory()->expert()->state(['last_name' => 'Bernard']), 'user')->create();
        $first = Expert::factory()->for(User::factory()->expert()->state(['last_name' => 'Adam']), 'user')->create();

        $this->getJson('/api/v1/experts')->assertJsonPath('data.0.id', $first->id);
        $this->getJson('/api/v1/experts?direction=desc')->assertJsonPath('data.1.id', $first->id);
    }

    public function test_active_assignments_are_counted(): void
    {
        $this->signIn(UserRole::Manager);
        $expert = Expert::factory()->create();

        foreach ([AssignmentStatus::Planned, AssignmentStatus::InProgress, AssignmentStatus::Cancelled, AssignmentStatus::Completed] as $status) {
            Assignment::factory()->create(['expert_id' => $expert->id, 'status' => $status]);
        }

        $this->getJson('/api/v1/experts')->assertOk()->assertJsonPath('data.0.active_assignments_count', 2);
    }
}
