<?php

namespace Tests\Feature\Claims;

use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ExpertReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClaimWorkflowTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function nonWriterRoles(): array
    {
        return ['superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    private function transition(Claim $claim, string $status, ?string $reason = null): TestResponse
    {
        return $this->patchJson(
            "/api/v1/claims/{$claim->id}/status",
            array_filter(['status' => $status, 'reason' => $reason], fn ($value) => $value !== null),
        );
    }

    public function test_manager_moves_a_claim_through_the_manual_steps(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Declared]);

        $this->transition($claim, 'under_analysis')->assertOk()->assertJsonPath('data.status', 'under_analysis');
        $this->transition($claim, 'awaiting_expertise')
            ->assertOk()
            ->assertJsonPath('data.status', 'awaiting_expertise')
            ->assertJsonPath('data.status_label', 'En attente d\'expertise');

        $histories = $claim->statusHistories()->oldest('id')->get();
        $this->assertCount(2, $histories);
        $this->assertSame(ClaimStatus::Declared, $histories[0]->previous_status);
        $this->assertSame(ClaimStatus::UnderAnalysis, $histories[0]->new_status);
        $this->assertSame($manager->id, $histories[1]->changed_by);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'claim.status_changed', 'entity_id' => $claim->id, 'user_id' => $manager->id,
        ]);
    }

    public function test_invalid_transition_is_refused_and_leaves_no_trace(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Declared]);

        $this->transition($claim, 'closed')->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(ClaimStatus::Declared, $claim->fresh()->status);
        $this->assertSame(0, $claim->statusHistories()->count());
    }

    public function test_expertise_transitions_cannot_be_requested_directly(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::AwaitingExpertise]);

        $response = $this->transition($claim, 'expertise_scheduled')->assertUnprocessable();

        $this->assertStringContainsString("processus d'expertise", $response->json('errors.status.0'));
        $this->assertSame(ClaimStatus::AwaitingExpertise, $claim->fresh()->status);
    }

    public function test_cancellation_requires_a_reason_and_keeps_it(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis]);

        $this->transition($claim, 'cancelled')->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->transition($claim, 'cancelled', 'Déclaration en double.')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.closed_at', null);

        $this->assertSame('Déclaration en double.', $claim->statusHistories()->latest('id')->first()->reason);
    }

    public function test_every_open_status_can_be_cancelled(): void
    {
        $this->signIn(UserRole::Manager);

        foreach (ClaimStatus::cases() as $status) {
            if ($status->isFinal()) {
                continue;
            }

            $claim = Claim::factory()->create(['status' => $status]);

            $this->transition($claim, 'cancelled', 'Annulé par l\'assuré.')
                ->assertOk()
                ->assertJsonPath('data.status', 'cancelled');
        }
    }

    public function test_closing_requires_a_validated_report(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::AwaitingValidation]);

        $this->transition($claim, 'closed')->assertUnprocessable()->assertJsonValidationErrors('status');

        // Un rapport encore en brouillon ne suffit pas
        ExpertReport::factory()->create(['claim_id' => $claim->id]);
        $this->transition($claim, 'closed')->assertUnprocessable();

        ExpertReport::factory()->validated()->create(['claim_id' => $claim->id]);
        $this->transition($claim, 'closed')
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.closed_at', fn ($value) => $value !== null);

        $this->assertNotNull($claim->fresh()->closed_at);
    }

    public function test_final_claims_cannot_change_status(): void
    {
        $this->signIn(UserRole::Manager);

        foreach ([ClaimStatus::Closed, ClaimStatus::Cancelled] as $status) {
            $claim = Claim::factory()->create(['status' => $status]);

            $this->transition($claim, 'under_analysis')->assertUnprocessable();
            $this->transition($claim, 'cancelled', 'Test.')->assertUnprocessable();
        }
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_change_status(UserRole $role): void
    {
        $this->signIn($role);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Declared]);

        $this->transition($claim, 'under_analysis')->assertForbidden();

        $this->assertSame(ClaimStatus::Declared, $claim->fresh()->status);
    }

    public function test_history_is_chronological_and_readable_by_staff_only(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Declared]);
        $this->transition($claim, 'under_analysis')->assertOk();
        $this->transition($claim, 'cancelled', 'Doublon.')->assertOk();

        $this->getJson("/api/v1/claims/{$claim->id}/history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.new_status.value', 'under_analysis')
            ->assertJsonPath('data.1.new_status.value', 'cancelled')
            ->assertJsonPath('data.1.reason', 'Doublon.')
            ->assertJsonPath('data.1.author.id', auth()->id());

        $this->signIn(UserRole::Supervisor);
        $this->getJson("/api/v1/claims/{$claim->id}/history")->assertOk();

        $this->signInAsExpert();
        $this->getJson("/api/v1/claims/{$claim->id}/history")->assertForbidden();
    }
}
