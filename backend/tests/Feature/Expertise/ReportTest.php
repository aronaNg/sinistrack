<?php

namespace Tests\Feature\Expertise;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Expert;
use App\Models\ExpertReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsExpertiseData;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use BuildsExpertiseData, RefreshDatabase, SignsIn;

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'findings' => 'Choc avant gauche, longeron déformé.',
            'damage_description' => 'Aile, pare-chocs et phare à remplacer.',
            'repair_estimate' => '3200.50',
            'repair_duration_days' => 6,
            'recommendations' => 'Réparation économiquement viable.',
        ], $overrides);
    }

    // --- Création et modification ---

    public function test_assigned_expert_creates_a_draft_report(): void
    {
        [$claim, $expert] = $this->claimWithAssignment(ClaimStatus::ExpertiseInProgress, AssignmentStatus::InProgress);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/claims/{$claim->id}/reports", ['findings' => 'Premier constat.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.findings', 'Premier constat.')
            ->assertJsonPath('data.repair_estimate', null)
            ->assertJsonPath('data.expert.id', $expert->id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'report.created', 'user_id' => $expert->user_id]);
    }

    public function test_report_requires_an_expertise_in_progress(): void
    {
        [$claim, $expert] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::InProgress);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/claims/{$claim->id}/reports", $this->payload())->assertConflict();
    }

    public function test_only_the_expert_with_a_started_assignment_can_create_a_report(): void
    {
        [$claim] = $this->claimWithAssignment(ClaimStatus::ExpertiseInProgress, AssignmentStatus::InProgress);

        $this->signInAsExpert();
        $this->postJson("/api/v1/claims/{$claim->id}/reports", $this->payload())->assertForbidden();

        $this->signIn(UserRole::Manager);
        $this->postJson("/api/v1/claims/{$claim->id}/reports", $this->payload())->assertForbidden();

        // Affectation seulement planifiée : l'expertise n'a pas démarré
        [$scheduled, $planned] = $this->claimWithAssignment(ClaimStatus::ExpertiseScheduled, AssignmentStatus::Planned);
        $this->actingAs($planned->user);
        $this->postJson("/api/v1/claims/{$scheduled->id}/reports", $this->payload())->assertForbidden();
    }

    public function test_only_one_open_report_per_claim(): void
    {
        [$claim, $expert] = $this->claimWithAssignment(ClaimStatus::ExpertiseInProgress, AssignmentStatus::InProgress);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/claims/{$claim->id}/reports", $this->payload())->assertCreated();
        $this->postJson("/api/v1/claims/{$claim->id}/reports", $this->payload())->assertConflict();
    }

    public function test_expert_edits_a_draft_but_not_someone_elses(): void
    {
        [, $expert, , $report] = $this->claimWithReport(ClaimStatus::ExpertiseInProgress, ReportStatus::Draft);

        $this->actingAs($expert->user);
        $this->putJson("/api/v1/reports/{$report->id}", ['repair_estimate' => '4100'])
            ->assertOk()
            ->assertJsonPath('data.repair_estimate', '4100.00');

        $this->assertDatabaseHas('audit_logs', ['action' => 'report.updated', 'user_id' => $expert->user_id]);

        $this->signInAsExpert();
        $this->putJson("/api/v1/reports/{$report->id}", ['findings' => 'Intrusion'])->assertForbidden();
    }

    public function test_report_fields_are_validated(): void
    {
        [, $expert, , $report] = $this->claimWithReport(ClaimStatus::ExpertiseInProgress, ReportStatus::Draft);
        $this->actingAs($expert->user);

        $this->putJson("/api/v1/reports/{$report->id}", ['repair_estimate' => '-5', 'repair_duration_days' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['repair_estimate', 'repair_duration_days']);
    }

    // --- Soumission ---

    public function test_incomplete_report_cannot_be_submitted(): void
    {
        [$claim, $expert, , $report] = $this->claimWithReport(ClaimStatus::ExpertiseInProgress, ReportStatus::Draft, [
            'findings' => 'Constat partiel.',
            'damage_description' => null,
            'repair_estimate' => null,
            'repair_duration_days' => null,
        ]);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/reports/{$report->id}/submit")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['damage_description', 'repair_estimate', 'repair_duration_days']);

        $this->assertSame(ReportStatus::Draft, $report->fresh()->status);
        $this->assertSame(ClaimStatus::ExpertiseInProgress, $claim->fresh()->status);
    }

    public function test_submitting_moves_the_claim_and_notifies_the_manager(): void
    {
        [$claim, $expert, , $report] = $this->claimWithReport(ClaimStatus::ExpertiseInProgress, ReportStatus::Draft);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/reports/{$report->id}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.submitted_at', fn ($value) => $value !== null);

        $this->assertSame(ClaimStatus::ReportSubmitted, $claim->fresh()->status);
        $this->assertSame($expert->user_id, $claim->statusHistories()->latest('id')->first()->changed_by);

        $notification = $claim->manager->notifications()->first();
        $this->assertSame('report_submitted', $notification->data['type']);
        $this->assertSame($claim->claim_number, $notification->data['claim_number']);
    }

    public function test_a_submitted_report_cannot_be_edited_or_submitted_again(): void
    {
        [, $expert, , $report] = $this->claimWithReport(ClaimStatus::ReportSubmitted, ReportStatus::Submitted, ['submitted_at' => now()]);
        $this->actingAs($expert->user);

        $this->putJson("/api/v1/reports/{$report->id}", ['findings' => 'Modification tardive'])->assertConflict();
        $this->postJson("/api/v1/reports/{$report->id}/submit")->assertConflict();
    }

    // --- Validation ---

    public function test_manager_validates_a_submitted_report(): void
    {
        [$claim, $expert, $assignment, $report] = $this->claimWithReport(
            ClaimStatus::AwaitingValidation,
            ReportStatus::Submitted,
            ['submitted_at' => now()],
        );
        $manager = $this->signIn(UserRole::Manager);

        $this->postJson("/api/v1/reports/{$report->id}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', 'validated')
            ->assertJsonPath('data.validated_by.id', $manager->id);

        $this->assertSame(AssignmentStatus::Completed, $assignment->fresh()->status);
        $this->assertSame(ClaimStatus::AwaitingValidation, $claim->fresh()->status);
        $this->assertSame('report_validated', $expert->user->notifications()->first()->data['type']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.validated', 'user_id' => $manager->id]);
    }

    public function test_validation_requires_the_claim_to_be_awaiting_validation(): void
    {
        [$claim, , , $report] = $this->claimWithReport(ClaimStatus::ReportSubmitted, ReportStatus::Submitted, ['submitted_at' => now()]);
        $this->signIn(UserRole::Manager);

        $this->postJson("/api/v1/reports/{$report->id}/validate")->assertConflict();

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
    }

    public function test_only_a_submitted_report_can_be_validated(): void
    {
        [, , , $draft] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Draft);
        $this->signIn(UserRole::Manager);

        $this->postJson("/api/v1/reports/{$draft->id}/validate")->assertConflict();
    }

    public function test_an_expert_cannot_validate_or_reject_their_own_report(): void
    {
        [, $expert, , $report] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Submitted, ['submitted_at' => now()]);
        $this->actingAs($expert->user);

        $this->postJson("/api/v1/reports/{$report->id}/validate")->assertForbidden();
        $this->postJson("/api/v1/reports/{$report->id}/reject", ['reason' => 'Test'])->assertForbidden();

        $this->assertSame(ReportStatus::Submitted, $report->fresh()->status);
    }

    public function test_supervisor_cannot_validate_or_reject(): void
    {
        [, , , $report] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Submitted, ['submitted_at' => now()]);
        $this->signIn(UserRole::Supervisor);

        $this->postJson("/api/v1/reports/{$report->id}/validate")->assertForbidden();
        $this->postJson("/api/v1/reports/{$report->id}/reject", ['reason' => 'Test'])->assertForbidden();
    }

    public function test_a_validated_report_is_immutable(): void
    {
        [, $expert, , $report] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Validated);
        $this->actingAs($expert->user);

        $this->putJson("/api/v1/reports/{$report->id}", ['findings' => 'Changement'])->assertConflict();
    }

    // --- Rejet et correction ---

    public function test_rejection_requires_a_reason_and_sends_the_report_back(): void
    {
        [$claim, $expert, , $report] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Submitted, ['submitted_at' => now()]);
        $manager = $this->signIn(UserRole::Manager);

        $this->postJson("/api/v1/reports/{$report->id}/reject", [])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson("/api/v1/reports/{$report->id}/reject", ['reason' => 'Chiffrage incomplet.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Chiffrage incomplet.');

        $this->assertSame(ClaimStatus::Rejected, $claim->fresh()->status);
        $this->assertSame('Chiffrage incomplet.', $claim->statusHistories()->latest('id')->first()->reason);
        $this->assertSame('report_rejected', $expert->user->notifications()->first()->data['type']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.rejected', 'user_id' => $manager->id]);
    }

    public function test_expert_corrects_a_rejected_report_and_submits_it_again(): void
    {
        [$claim, $expert, , $report] = $this->claimWithReport(ClaimStatus::Rejected, ReportStatus::Rejected, [
            'rejection_reason' => 'Chiffrage incomplet.',
        ]);
        $this->actingAs($expert->user);

        $this->putJson("/api/v1/reports/{$report->id}", ['repair_estimate' => '4100.00'])
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->assertSame(ClaimStatus::ExpertiseInProgress, $claim->fresh()->status);
        $this->assertSame("Correction du rapport par l'expert.", $claim->statusHistories()->latest('id')->first()->reason);

        $this->postJson("/api/v1/reports/{$report->id}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->assertSame(ClaimStatus::ReportSubmitted, $claim->fresh()->status);
    }

    // --- Consultation ---

    public function test_report_visibility(): void
    {
        [$claim, $owner, , $report] = $this->claimWithReport(ClaimStatus::ReportSubmitted, ReportStatus::Submitted, ['submitted_at' => now()]);

        $this->signIn(UserRole::Supervisor);
        $this->getJson("/api/v1/claims/{$claim->id}/reports")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/reports/{$report->id}")->assertOk();

        $this->actingAs($owner->user);
        $this->getJson("/api/v1/claims/{$claim->id}/reports")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/reports/{$report->id}")->assertOk()->assertJsonPath('data.expert.id', $owner->id);

        $this->actingAs(Expert::factory()->create()->user);
        $this->getJson("/api/v1/claims/{$claim->id}/reports")->assertForbidden();
        $this->getJson("/api/v1/reports/{$report->id}")->assertForbidden();
    }

    public function test_only_one_validated_report_can_exist_per_claim(): void
    {
        [$claim] = $this->claimWithReport(ClaimStatus::AwaitingValidation, ReportStatus::Validated);
        [, , $assignment] = [$claim, null, $claim->assignments()->first()];
        $second = ExpertReport::factory()->create([
            'claim_id' => $claim->id,
            'expert_id' => $assignment->expert_id,
            'assignment_id' => $assignment->id,
            'status' => ReportStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $this->signIn(UserRole::Manager);

        $this->postJson("/api/v1/reports/{$second->id}/validate")->assertConflict();
    }
}
