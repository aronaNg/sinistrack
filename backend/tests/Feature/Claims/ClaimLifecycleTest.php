<?php

namespace Tests\Feature\Claims;

use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Expert;
use App\Models\Insurer;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClaimLifecycleTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    public function test_a_claim_goes_from_declaration_to_closure_with_a_complete_history(): void
    {
        // 1. Un gestionnaire crée un sinistre avec un véhicule existant
        $manager = $this->signIn(UserRole::Manager);
        $client = Client::factory()->create();
        $vehicle = Vehicle::factory()->for($client)->create();

        $claimId = $this->postJson('/api/v1/claims', [
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'insurer_id' => Insurer::factory()->create()->id,
            'incident_date' => now()->subDays(2)->toDateTimeString(),
            'incident_location' => 'Besançon',
            'incident_type' => 'collision',
            'severity' => 'medium',
            'description' => 'Collision entre deux véhicules.',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/claims/{$claimId}/status", ['status' => 'under_analysis'])->assertOk();
        $this->patchJson("/api/v1/claims/{$claimId}/status", ['status' => 'awaiting_expertise'])->assertOk();

        // 2. Il affecte un expert
        $expert = Expert::factory()->create();
        $assignmentId = $this->postJson("/api/v1/claims/{$claimId}/assignments", [
            'expert_id' => $expert->id,
            'scheduled_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertCreated()->json('data.id');

        // 3. Un expert non affecté tente d'accéder au dossier : accès refusé
        $this->actingAs(Expert::factory()->create()->user);
        $this->getJson("/api/v1/claims/{$claimId}")->assertForbidden();

        // L'expert affecté voit le dossier, démarre l'expertise et rédige son rapport
        $this->actingAs($expert->user);
        $this->getJson("/api/v1/claims/{$claimId}")->assertOk();
        $this->postJson("/api/v1/assignments/{$assignmentId}/start")->assertOk();

        $reportId = $this->postJson("/api/v1/claims/{$claimId}/reports", [
            'findings' => 'Choc avant gauche.',
            'damage_description' => 'Aile et phare à remplacer.',
            'repair_estimate' => '2800.00',
            'repair_duration_days' => 4,
        ])->assertCreated()->json('data.id');

        // 4. L'expert soumet son rapport
        $this->postJson("/api/v1/reports/{$reportId}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');

        // 5. Le gestionnaire vérifie puis valide le rapport
        $this->actingAs($manager);
        $this->patchJson("/api/v1/claims/{$claimId}/status", ['status' => 'awaiting_validation'])->assertOk();
        $this->postJson("/api/v1/reports/{$reportId}/validate")->assertOk()->assertJsonPath('data.status', 'validated');

        // 6. Le dossier passe au statut clôturé
        $this->patchJson("/api/v1/claims/{$claimId}/status", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.closed_at', fn ($value) => $value !== null);

        // 7. L'historique conserve chaque changement, dans l'ordre
        $history = $this->getJson("/api/v1/claims/{$claimId}/history")->assertOk();

        $this->assertSame(
            [
                'declared', 'under_analysis', 'awaiting_expertise', 'expertise_scheduled',
                'expertise_in_progress', 'report_submitted', 'awaiting_validation', 'closed',
            ],
            collect($history->json('data'))->pluck('new_status.value')->all(),
        );
        $this->assertSame($expert->user_id, $history->json('data.5.author.id'));
        $this->assertSame($manager->id, $history->json('data.7.author.id'));
    }
}
