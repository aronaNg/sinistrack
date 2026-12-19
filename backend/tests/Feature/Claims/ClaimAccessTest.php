<?php

namespace Tests\Feature\Claims;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClaimAccessTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @param array<string, mixed> $assignment */
    private function assign(Claim $claim, Expert $expert, array $assignment = []): Assignment
    {
        return Assignment::factory()->create(array_merge(
            ['claim_id' => $claim->id, 'expert_id' => $expert->id],
            $assignment,
        ));
    }

    public function test_expert_only_sees_the_claims_assigned_to_them(): void
    {
        $expert = $this->signInAsExpert();
        $mine = Claim::factory()->count(2)->create();
        $others = Claim::factory()->count(3)->create();
        foreach ($mine as $claim) {
            $this->assign($claim, $expert);
        }
        $this->assign($others->first(), Expert::factory()->create());

        $response = $this->getJson('/api/v1/claims')->assertOk()->assertJsonPath('meta.total', 2);

        $this->assertEqualsCanonicalizing($mine->pluck('id')->all(), collect($response->json('data'))->pluck('id')->all());
    }

    public function test_expert_can_open_an_assigned_claim(): void
    {
        $expert = $this->signInAsExpert();
        $claim = Claim::factory()->create();
        $this->assign($claim, $expert);

        $this->getJson("/api/v1/claims/{$claim->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $claim->id)
            ->assertJsonPath('data.vehicle.id', $claim->vehicle_id)
            ->assertJsonPath('data.available_transitions', []);
    }

    public function test_expert_cannot_open_a_claim_by_guessing_its_id(): void
    {
        $this->signInAsExpert();
        $foreign = Claim::factory()->create();
        $this->assign($foreign, Expert::factory()->create());

        $this->getJson("/api/v1/claims/{$foreign->id}")->assertForbidden();
        $this->getJson("/api/v1/claims/{$foreign->id}/notes")->assertForbidden();
        $this->getJson("/api/v1/claims/{$foreign->id}/history")->assertForbidden();
    }

    public function test_expert_loses_access_when_the_assignment_is_cancelled(): void
    {
        $expert = $this->signInAsExpert();
        $claim = Claim::factory()->create();
        $this->assign($claim, $expert, ['status' => AssignmentStatus::Cancelled]);

        $this->getJson("/api/v1/claims/{$claim->id}")->assertForbidden();
        $this->getJson('/api/v1/claims')->assertJsonPath('meta.total', 0);
    }

    public function test_expert_without_a_profile_sees_nothing(): void
    {
        $this->signIn(UserRole::Expert);
        $claim = Claim::factory()->create();

        $this->getJson('/api/v1/claims')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/claims/{$claim->id}")->assertForbidden();
    }

    public function test_expert_cannot_modify_an_assigned_claim(): void
    {
        $expert = $this->signInAsExpert();
        $claim = Claim::factory()->create(['status' => ClaimStatus::Closed]);
        $this->assign($claim, $expert);
        $manager = User::factory()->manager()->create();

        $this->postJson('/api/v1/claims', [])->assertForbidden();
        $this->putJson("/api/v1/claims/{$claim->id}", [])->assertForbidden();
        $this->patchJson("/api/v1/claims/{$claim->id}/status", ['status' => 'cancelled', 'reason' => 'x'])->assertForbidden();
        $this->patchJson("/api/v1/claims/{$claim->id}/manager", ['manager_id' => $manager->id])->assertForbidden();
        $this->postJson("/api/v1/claims/{$claim->id}/archive")->assertForbidden();
    }

    public function test_supervisor_can_read_everything_but_change_nothing(): void
    {
        $this->signIn(UserRole::Supervisor);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Declared]);

        $this->getJson('/api/v1/claims')->assertOk();
        $this->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $this->getJson("/api/v1/claims/{$claim->id}/history")->assertOk();
        $this->getJson("/api/v1/claims/{$claim->id}/notes")->assertOk();

        $this->patchJson("/api/v1/claims/{$claim->id}/status", ['status' => 'under_analysis'])->assertForbidden();
        $this->postJson("/api/v1/claims/{$claim->id}/notes", ['content' => 'Test'])->assertForbidden();
    }
}
