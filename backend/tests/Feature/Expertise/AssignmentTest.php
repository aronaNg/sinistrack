<?php

namespace Tests\Feature\Expertise;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsExpertiseData;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class AssignmentTest extends TestCase
{
    use BuildsExpertiseData, RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function nonWriterRoles(): array
    {
        return ['superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Expert $expert, array $overrides = []): array
    {
        return array_merge([
            'expert_id' => $expert->id,
            'scheduled_at' => now()->addDays(2)->toDateTimeString(),
            'notes' => 'Véhicule au garage de Belfort.',
        ], $overrides);
    }

    private function awaitingClaim(): Claim
    {
        return Claim::factory()->create(['status' => ClaimStatus::AwaitingExpertise]);
    }

    // --- Affectation ---

    public function test_manager_assigns_an_expert_and_the_claim_is_scheduled(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $claim = $this->awaitingClaim();
        $expert = Expert::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($expert))
            ->assertCreated()
            ->assertJsonPath('data.status', 'planned')
            ->assertJsonPath('data.expert.id', $expert->id)
            ->assertJsonPath('data.assigned_by.id', $manager->id);

        $this->assertSame(ClaimStatus::ExpertiseScheduled, $claim->fresh()->status);

        $history = $claim->statusHistories()->latest('id')->first();
        $this->assertSame(ClaimStatus::ExpertiseScheduled, $history->new_status);
        $this->assertSame($manager->id, $history->changed_by);

        $this->assertSame(1, $expert->user->notifications()->count());
        $this->assertSame('expert_assigned', $expert->user->notifications()->first()->data['type']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.created', 'user_id' => $manager->id]);
    }

    public function test_assignment_requires_a_claim_awaiting_expertise(): void
    {
        $this->signIn(UserRole::Manager);
        $expert = Expert::factory()->create();

        foreach ([ClaimStatus::Declared, ClaimStatus::UnderAnalysis, ClaimStatus::ExpertiseScheduled] as $status) {
            $claim = Claim::factory()->create(['status' => $status]);

            $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($expert))->assertConflict();
        }

        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_expert_must_be_available_and_active(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->awaitingClaim();

        $unavailable = Expert::factory()->create(['is_available' => false]);
        $inactive = Expert::factory()->for(User::factory()->expert()->inactive(), 'user')->create();

        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($unavailable))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expert_id');
        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($inactive))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expert_id');

        $this->assertSame(ClaimStatus::AwaitingExpertise, $claim->fresh()->status);
    }

    public function test_schedule_date_is_required_and_must_be_in_the_future(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = $this->awaitingClaim();
        $expert = Expert::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($expert, ['scheduled_at' => now()->subDay()->toDateTimeString()]))
            ->assertJsonValidationErrors('scheduled_at');
        $this->postJson("/api/v1/claims/{$claim->id}/assignments", ['expert_id' => $expert->id])
            ->assertJsonValidationErrors('scheduled_at');
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_assign_an_expert(UserRole $role): void
    {
        $this->signIn($role);
        $claim = $this->awaitingClaim();

        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload(Expert::factory()->create()))->assertForbidden();
    }

    // --- Consultation ---

    public function test_staff_sees_every_assignment_and_an_expert_only_their_own(): void
    {
        $claim = $this->awaitingClaim();
        $cancelled = Expert::factory()->create();
        $current = Expert::factory()->create();
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => $cancelled->id, 'status' => AssignmentStatus::Cancelled]);
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => $current->id, 'status' => AssignmentStatus::Planned]);

        $this->signIn(UserRole::Supervisor);
        $this->getJson("/api/v1/claims/{$claim->id}/assignments")->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($current->user);
        $this->getJson("/api/v1/claims/{$claim->id}/assignments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.expert.id', $current->id);

        // L'expert dont l'affectation est annulée n'a plus accès au dossier
        $this->actingAs($cancelled->user);
        $this->getJson("/api/v1/claims/{$claim->id}/assignments")->assertForbidden();
    }

    // --- Annulation ---

    public function test_manager_cancels_a_planned_assignment(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        [$claim, $expert, $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);

        $this->postJson("/api/v1/assignments/{$assignment->id}/cancel", ['reason' => 'Expert indisponible.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(ClaimStatus::AwaitingExpertise, $claim->fresh()->status);

        $history = $claim->statusHistories()->latest('id')->first();
        $this->assertSame('Expert indisponible.', $history->reason);
        $this->assertSame($manager->id, $history->changed_by);

        $this->assertSame('assignment_cancelled', $expert->user->notifications()->first()->data['type']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.cancelled', 'user_id' => $manager->id]);
    }

    public function test_a_cancelled_assignment_can_be_replaced(): void
    {
        $this->signIn(UserRole::Manager);
        [$claim, , $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);
        $this->postJson("/api/v1/assignments/{$assignment->id}/cancel")->assertOk();

        $replacement = Expert::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/assignments", $this->payload($replacement))
            ->assertCreated()
            ->assertJsonPath('data.expert.id', $replacement->id);
    }

    public function test_only_a_planned_assignment_can_be_cancelled(): void
    {
        $this->signIn(UserRole::Manager);
        [, , $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseInProgress, AssignmentStatus::InProgress);

        $this->postJson("/api/v1/assignments/{$assignment->id}/cancel")->assertConflict();
    }

    public function test_an_expert_cannot_cancel_an_assignment(): void
    {
        [, $expert, $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/assignments/{$assignment->id}/cancel")->assertForbidden();
    }

    // --- Démarrage de l'expertise ---

    public function test_assigned_expert_starts_the_expertise(): void
    {
        [$claim, $expert, $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/assignments/{$assignment->id}/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->assertSame(ClaimStatus::ExpertiseInProgress, $claim->fresh()->status);
        $this->assertSame($expert->user_id, $claim->statusHistories()->latest('id')->first()->changed_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'assignment.started', 'user_id' => $expert->user_id]);
    }

    public function test_another_expert_cannot_start_the_expertise(): void
    {
        [$claim, , $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);
        $this->signInAsExpert();

        $this->postJson("/api/v1/assignments/{$assignment->id}/start")->assertForbidden();

        $this->assertSame(ClaimStatus::ExpertiseScheduled, $claim->fresh()->status);
    }

    public function test_manager_can_start_the_expertise_and_it_cannot_be_started_twice(): void
    {
        $this->signIn(UserRole::Manager);
        [, , $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);

        $this->postJson("/api/v1/assignments/{$assignment->id}/start")->assertOk();
        $this->postJson("/api/v1/assignments/{$assignment->id}/start")->assertConflict();
    }

    public function test_supervisor_cannot_start_the_expertise(): void
    {
        $this->signIn(UserRole::Supervisor);
        [, , $assignment] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);

        $this->postJson("/api/v1/assignments/{$assignment->id}/start")->assertForbidden();
    }
}
