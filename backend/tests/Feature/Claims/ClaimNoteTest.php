<?php

namespace Tests\Feature\Claims;

use App\Enums\UserRole;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\ClaimNote;
use App\Models\Expert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClaimNoteTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    public function test_manager_notes_are_internal_by_default(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/notes", ['content' => 'Pièces manquantes.'])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true)
            ->assertJsonPath('data.author.id', $manager->id)
            ->assertJsonPath('data.author.role', 'manager');
    }

    public function test_manager_can_write_a_public_note(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/notes", ['content' => 'Expertise le 12.', 'is_internal' => false])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false);
    }

    public function test_content_is_required(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();

        $this->postJson("/api/v1/claims/{$claim->id}/notes", [])->assertJsonValidationErrors('content');
    }

    public function test_assigned_expert_can_only_write_public_notes(): void
    {
        $expert = $this->signInAsExpert();
        $claim = Claim::factory()->create();
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => $expert->id]);

        $this->postJson("/api/v1/claims/{$claim->id}/notes", ['content' => 'Véhicule inspecté.', 'is_internal' => true])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false);
    }

    public function test_unassigned_expert_cannot_read_or_write_notes(): void
    {
        $this->signInAsExpert();
        $claim = Claim::factory()->create();
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => Expert::factory()->create()->id]);

        $this->getJson("/api/v1/claims/{$claim->id}/notes")->assertForbidden();
        $this->postJson("/api/v1/claims/{$claim->id}/notes", ['content' => 'Intrusion'])->assertForbidden();
    }

    public function test_internal_notes_are_hidden_from_experts(): void
    {
        $expert = $this->signInAsExpert();
        $claim = Claim::factory()->create();
        Assignment::factory()->create(['claim_id' => $claim->id, 'expert_id' => $expert->id]);
        ClaimNote::factory()->create(['claim_id' => $claim->id, 'content' => 'Note interne', 'is_internal' => true]);
        ClaimNote::factory()->create(['claim_id' => $claim->id, 'content' => 'Note partagée', 'is_internal' => false]);

        $this->getJson("/api/v1/claims/{$claim->id}/notes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'Note partagée');
    }

    public function test_staff_sees_all_notes_in_chronological_order(): void
    {
        $this->signIn(UserRole::Supervisor);
        $claim = Claim::factory()->create();
        $first = ClaimNote::factory()->create(['claim_id' => $claim->id, 'is_internal' => true]);
        $second = ClaimNote::factory()->create(['claim_id' => $claim->id, 'is_internal' => false]);

        $this->getJson("/api/v1/claims/{$claim->id}/notes")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }
}
