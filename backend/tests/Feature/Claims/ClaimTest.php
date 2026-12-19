<?php

namespace Tests\Feature\Claims;

use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Client;
use App\Models\Insurer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClaimTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function staffRoles(): array
    {
        return ['admin' => [UserRole::Admin], 'gestionnaire' => [UserRole::Manager], 'superviseur' => [UserRole::Supervisor]];
    }

    /** @return array<string, array{UserRole}> */
    public static function writerRoles(): array
    {
        return ['admin' => [UserRole::Admin], 'gestionnaire' => [UserRole::Manager]];
    }

    /** @return array<string, array{UserRole}> */
    public static function nonWriterRoles(): array
    {
        return ['superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        $client = Client::factory()->create();
        $vehicle = Vehicle::factory()->for($client)->create();

        return array_merge([
            'client_id' => $client->id,
            'vehicle_id' => $vehicle->id,
            'insurer_id' => Insurer::factory()->create()->id,
            'policy_number' => 'POL-2026-77',
            'incident_date' => now()->subDays(3)->toDateTimeString(),
            'incident_location' => 'Besançon',
            'incident_type' => 'collision',
            'severity' => 'medium',
            'description' => 'Collision entre deux véhicules.',
            'estimated_amount' => '2500.50',
            'due_at' => now()->addDays(10)->toDateTimeString(),
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private function updatePayload(Claim $claim, array $overrides = []): array
    {
        return array_merge([
            'insurer_id' => $claim->insurer_id,
            'incident_date' => $claim->incident_date->toDateTimeString(),
            'incident_location' => $claim->incident_location,
            'incident_type' => $claim->incident_type->value,
            'severity' => $claim->severity->value,
            'description' => $claim->description,
        ], $overrides);
    }

    // --- Autorisations ---

    public function test_guest_cannot_list_claims(): void
    {
        $this->getJson('/api/v1/claims')->assertUnauthorized();
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_list_all_claims(UserRole $role): void
    {
        $this->signIn($role);
        Claim::factory()->count(3)->create();

        $this->getJson('/api/v1/claims')->assertOk()->assertJsonPath('meta.total', 3);
    }

    #[DataProvider('writerRoles')]
    public function test_writers_can_create_a_claim(UserRole $role): void
    {
        $user = $this->signIn($role);

        $this->postJson('/api/v1/claims', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.claim_number', 'CLM-'.now()->year.'-000001')
            ->assertJsonPath('data.status', 'declared')
            ->assertJsonPath('data.manager.id', $user->id);

        $this->assertDatabaseHas('claim_status_histories', ['new_status' => 'declared', 'changed_by' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'claim.created', 'user_id' => $user->id]);
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_create_a_claim(UserRole $role): void
    {
        $this->signIn($role);

        $this->postJson('/api/v1/claims', $this->payload())->assertForbidden();

        $this->assertDatabaseCount('claims', 0);
    }

    // --- Création ---

    public function test_claim_numbers_increment_and_restart_each_year(): void
    {
        $this->signIn(UserRole::Manager);
        $year = now()->year;

        $this->postJson('/api/v1/claims', $this->payload())->assertJsonPath('data.claim_number', "CLM-{$year}-000001");
        $this->postJson('/api/v1/claims', $this->payload())->assertJsonPath('data.claim_number', "CLM-{$year}-000002");

        $this->travelTo(now()->addYear()->startOfYear()->addHours(10));
        $nextYear = $year + 1;

        $this->postJson('/api/v1/claims', $this->payload())->assertJsonPath('data.claim_number', "CLM-{$nextYear}-000001");
    }

    public function test_vehicle_must_belong_to_the_client(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/claims', $this->payload(['vehicle_id' => Vehicle::factory()->create()->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_id');
    }

    public function test_required_fields_are_validated(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/claims', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'client_id', 'vehicle_id', 'insurer_id', 'incident_date',
                'incident_location', 'incident_type', 'severity', 'description',
            ]);
    }

    public function test_amounts_and_dates_are_validated(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/claims', $this->payload(['estimated_amount' => '-5']))->assertJsonValidationErrors('estimated_amount');
        $this->postJson('/api/v1/claims', $this->payload(['estimated_amount' => '10.123']))->assertJsonValidationErrors('estimated_amount');
        $this->postJson('/api/v1/claims', $this->payload(['incident_date' => now()->addDay()->toDateTimeString()]))->assertJsonValidationErrors('incident_date');
        $this->postJson('/api/v1/claims', $this->payload(['due_at' => now()->subYear()->toDateTimeString()]))->assertJsonValidationErrors('due_at');
        $this->postJson('/api/v1/claims', $this->payload(['incident_type' => 'meteorite']))->assertJsonValidationErrors('incident_type');
    }

    public function test_status_number_and_manager_cannot_be_set_by_the_caller(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $other = User::factory()->manager()->create();

        $this->postJson('/api/v1/claims', $this->payload([
            'status' => 'closed',
            'manager_id' => $other->id,
            'claim_number' => 'HACK-1',
            'closed_at' => now()->toDateTimeString(),
        ]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'declared')
            ->assertJsonPath('data.manager.id', $manager->id)
            ->assertJsonPath('data.closed_at', null)
            ->assertJsonMissingPath('data.hack');

        $this->assertDatabaseMissing('claims', ['claim_number' => 'HACK-1']);
    }

    // --- Détail ---

    public function test_manager_sees_the_available_transitions(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();

        $this->getJson("/api/v1/claims/{$claim->id}")
            ->assertOk()
            ->assertJsonPath('data.available_transitions.0.status', 'under_analysis')
            ->assertJsonPath('data.available_transitions.1.status', 'cancelled')
            ->assertJsonPath('data.client.id', $claim->client_id)
            ->assertJsonPath('data.vehicle.id', $claim->vehicle_id);
    }

    public function test_supervisor_has_no_available_transitions(): void
    {
        $this->signIn(UserRole::Supervisor);
        $claim = Claim::factory()->create();

        $this->getJson("/api/v1/claims/{$claim->id}")->assertOk()->assertJsonPath('data.available_transitions', []);
    }

    // --- Modification ---

    public function test_manager_can_update_an_open_claim_and_audit_keeps_only_field_names(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create(['incident_location' => 'Belfort']);
        $originalClient = $claim->client_id;

        $this->putJson("/api/v1/claims/{$claim->id}", $this->updatePayload($claim, [
            'incident_location' => 'Sochaux',
            'estimated_amount' => '1800',
            'client_id' => Client::factory()->create()->id, // ignoré : le client est figé
        ]))
            ->assertOk()
            ->assertJsonPath('data.incident_location', 'Sochaux')
            ->assertJsonPath('data.estimated_amount', '1800.00');

        $this->assertSame($originalClient, $claim->fresh()->client_id);

        $log = AuditLog::where('action', 'claim.updated')->firstOrFail();
        $this->assertSame($manager->id, $log->user_id);
        $this->assertContains('incident_location', $log->new_values['changed_fields']);
        $this->assertStringNotContainsString('Sochaux', json_encode($log->new_values));
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_update_a_claim(UserRole $role): void
    {
        $this->signIn($role);
        $claim = Claim::factory()->create();

        $this->putJson("/api/v1/claims/{$claim->id}", $this->updatePayload($claim, ['incident_location' => 'Hack']))
            ->assertForbidden();
    }

    public function test_closed_and_cancelled_claims_cannot_be_updated(): void
    {
        $this->signIn(UserRole::Manager);

        foreach ([ClaimStatus::Closed, ClaimStatus::Cancelled] as $status) {
            $claim = Claim::factory()->create(['status' => $status]);

            $this->putJson("/api/v1/claims/{$claim->id}", $this->updatePayload($claim))->assertConflict();
        }
    }

    // --- Recherche, filtres, tri ---

    public function test_search_matches_claim_number_client_and_plate(): void
    {
        $this->signIn(UserRole::Manager);
        $owner = Client::factory()->create(['last_name' => 'Zimmermann']);
        $vehicle = Vehicle::factory()->for($owner)->create(['registration_number' => 'AB-123-CD']);
        $target = Claim::factory()->create([
            'client_id' => $owner->id,
            'vehicle_id' => $vehicle->id,
            'claim_number' => 'CLM-2026-000042',
        ]);
        Claim::factory()->count(2)->create();

        foreach (['000042', 'zimmermann', 'ab123cd', 'zimmermann 000042'] as $term) {
            $this->getJson('/api/v1/claims?search='.urlencode($term))
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $target->id);
        }

        $this->getJson('/api/v1/claims?search='.urlencode('zimmermann nobody'))->assertJsonPath('meta.total', 0);
    }

    public function test_list_can_be_filtered(): void
    {
        $this->signIn(UserRole::Manager);
        $a = Claim::factory()->create([
            'status' => ClaimStatus::Declared, 'severity' => ClaimSeverity::High, 'incident_date' => now()->subDays(10),
        ]);
        Claim::factory()->create([
            'status' => ClaimStatus::UnderAnalysis, 'severity' => ClaimSeverity::Low, 'incident_date' => now()->subDays(40),
        ]);
        Claim::factory()->create([
            'status' => ClaimStatus::Closed, 'severity' => ClaimSeverity::Low, 'incident_date' => now()->subDays(80),
        ]);

        $this->getJson('/api/v1/claims?status[]=declared&status[]=under_analysis')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/claims?severity=low')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/claims?insurer_id='.$a->insurer_id)->assertJsonPath('meta.total', 1);

        $from = now()->subDays(50)->toDateString();
        $to = now()->subDays(5)->toDateString();
        $this->getJson("/api/v1/claims?incident_from={$from}&incident_to={$to}")->assertJsonPath('meta.total', 2);
    }

    public function test_overdue_filter_ignores_final_and_future_claims(): void
    {
        $this->signIn(UserRole::Manager);
        $late = Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis, 'due_at' => now()->subDays(2)]);
        Claim::factory()->create(['status' => ClaimStatus::Closed, 'due_at' => now()->subDays(2)]);
        Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis, 'due_at' => now()->addDays(2)]);
        Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis, 'due_at' => null]);

        $this->getJson('/api/v1/claims?overdue=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $late->id)
            ->assertJsonPath('data.0.is_overdue', true);
    }

    public function test_list_supports_sorting_and_pagination(): void
    {
        $this->signIn(UserRole::Manager);
        foreach (['100.00', '300.00', '200.00'] as $amount) {
            Claim::factory()->create(['estimated_amount' => $amount]);
        }

        $this->getJson('/api/v1/claims?sort=estimated_amount&direction=desc&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.estimated_amount', '300.00');
    }

    public function test_sort_column_is_restricted(): void
    {
        $this->signIn(UserRole::Manager);

        $this->getJson('/api/v1/claims?sort=description')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    // --- Archivage ---

    public function test_archived_claims_are_hidden_by_default(): void
    {
        $this->signIn(UserRole::Manager);
        $archived = Claim::factory()->create(['status' => ClaimStatus::Closed, 'archived_at' => now()]);
        Claim::factory()->create();

        $this->getJson('/api/v1/claims')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/claims?archived=1')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $archived->id);
    }

    public function test_only_final_claims_can_be_archived_and_restored(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $open = Claim::factory()->create(['status' => ClaimStatus::UnderAnalysis]);
        $closed = Claim::factory()->create(['status' => ClaimStatus::Closed]);

        $this->postJson("/api/v1/claims/{$open->id}/archive")->assertConflict();

        $this->postJson("/api/v1/claims/{$closed->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', fn ($value) => $value !== null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'claim.archived', 'user_id' => $manager->id]);

        $this->deleteJson("/api/v1/claims/{$closed->id}/archive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'claim.unarchived', 'user_id' => $manager->id]);
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_archive(UserRole $role): void
    {
        $this->signIn($role);
        $claim = Claim::factory()->create(['status' => ClaimStatus::Closed]);

        $this->postJson("/api/v1/claims/{$claim->id}/archive")->assertForbidden();
    }

    // --- Changement de gestionnaire ---

    public function test_admin_can_reassign_the_manager(): void
    {
        $admin = $this->signIn(UserRole::Admin);
        $claim = Claim::factory()->create();
        $previous = $claim->manager_id;
        $newManager = User::factory()->manager()->create();

        $this->patchJson("/api/v1/claims/{$claim->id}/manager", ['manager_id' => $newManager->id])
            ->assertOk()
            ->assertJsonPath('data.manager.id', $newManager->id);

        $log = AuditLog::where('action', 'claim.manager_changed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($previous, $log->old_values['manager_id']);
        $this->assertSame($newManager->id, $log->new_values['manager_id']);
    }

    public function test_managers_cannot_reassign_a_claim(): void
    {
        $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();

        $this->patchJson("/api/v1/claims/{$claim->id}/manager", ['manager_id' => User::factory()->manager()->create()->id])
            ->assertForbidden();
    }

    public function test_new_manager_must_be_an_active_manager(): void
    {
        $this->signIn(UserRole::Admin);
        $claim = Claim::factory()->create();

        $this->patchJson("/api/v1/claims/{$claim->id}/manager", ['manager_id' => User::factory()->supervisor()->create()->id])
            ->assertJsonValidationErrors('manager_id');
        $this->patchJson("/api/v1/claims/{$claim->id}/manager", ['manager_id' => User::factory()->manager()->inactive()->create()->id])
            ->assertJsonValidationErrors('manager_id');
    }
}
