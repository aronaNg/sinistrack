<?php

namespace Tests\Feature\Vehicles;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Client;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function nonWriterRoles(): array
    {
        return ['superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    /** @return array<string, array{UserRole}> */
    public static function nonAdminRoles(): array
    {
        return ['gestionnaire' => [UserRole::Manager], 'superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Client $client, array $overrides = []): array
    {
        return array_merge([
            'client_id' => $client->id,
            'registration_number' => 'AB-123-CD',
            'brand' => 'Renault',
            'model' => 'Clio',
            'year' => 2019,
            'vin' => 'VF1RJA00123456789',
            'mileage' => 84500,
        ], $overrides);
    }

    // --- Autorisations ---

    public function test_guest_cannot_list_vehicles(): void
    {
        $this->getJson('/api/v1/vehicles')->assertUnauthorized();
    }

    public function test_experts_cannot_list_vehicles(): void
    {
        $this->signIn(UserRole::Expert);

        $this->getJson('/api/v1/vehicles')->assertForbidden();
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_create_vehicles(UserRole $role): void
    {
        $this->signIn($role);
        $client = Client::factory()->create();

        $this->postJson('/api/v1/vehicles', $this->payload($client))->assertForbidden();

        $this->assertDatabaseCount('vehicles', 0);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admins_can_delete_vehicles(UserRole $role): void
    {
        $this->signIn($role);
        $vehicle = Vehicle::factory()->create();

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertForbidden();

        $this->assertNotSoftDeleted($vehicle);
    }

    // --- Création et normalisation ---

    public function test_manager_can_create_a_vehicle_with_normalized_plate_and_vin(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $client = Client::factory()->create();

        $this->postJson('/api/v1/vehicles', $this->payload($client, [
            'registration_number' => 'ab 123 cd',
            'vin' => 'vf1rja00123456789',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.registration_number', 'AB-123-CD')
            ->assertJsonPath('data.vin', 'VF1RJA00123456789')
            ->assertJsonPath('data.client.id', $client->id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle.created', 'user_id' => $manager->id]);
    }

    public function test_plate_uniqueness_applies_after_normalization(): void
    {
        $this->signIn(UserRole::Manager);
        $client = Client::factory()->create();
        Vehicle::factory()->for($client)->create(['registration_number' => 'AB-123-CD']);

        $this->postJson('/api/v1/vehicles', $this->payload($client, ['registration_number' => 'ab123cd', 'vin' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('registration_number');
    }

    public function test_vin_must_be_17_valid_characters(): void
    {
        $this->signIn(UserRole::Manager);
        $client = Client::factory()->create();

        $this->postJson('/api/v1/vehicles', $this->payload($client, ['vin' => 'TOOSHORT']))
            ->assertJsonValidationErrors('vin');

        // I, O et Q sont interdits dans un VIN
        $this->postJson('/api/v1/vehicles', $this->payload($client, ['vin' => 'VF1RJA0012345678O']))
            ->assertJsonValidationErrors('vin');
    }

    public function test_client_must_exist_and_not_be_deleted(): void
    {
        $this->signIn(UserRole::Manager);
        $deleted = Client::factory()->create();
        $deleted->delete();

        $this->postJson('/api/v1/vehicles', $this->payload($deleted))->assertJsonValidationErrors('client_id');
        $this->postJson('/api/v1/vehicles', array_merge($this->payload($deleted), ['client_id' => 999999]))
            ->assertJsonValidationErrors('client_id');
    }

    public function test_year_cannot_be_in_the_far_future(): void
    {
        $this->signIn(UserRole::Manager);
        $client = Client::factory()->create();

        $this->postJson('/api/v1/vehicles', $this->payload($client, ['year' => now()->year + 5]))
            ->assertJsonValidationErrors('year');
    }

    // --- Liste et recherche ---

    public function test_list_can_be_filtered_by_client(): void
    {
        $this->signIn(UserRole::Supervisor);
        $owner = Client::factory()->create();
        Vehicle::factory()->count(2)->for($owner)->create();
        Vehicle::factory()->count(3)->create();

        $this->getJson("/api/v1/vehicles?client_id={$owner->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_search_covers_plate_brand_and_owner_name(): void
    {
        $this->signIn(UserRole::Manager);
        $owner = Client::factory()->create(['last_name' => 'Zimmermann']);
        Vehicle::factory()->for($owner)->create(['brand' => 'Toyota', 'registration_number' => 'AB-123-CD']);
        Vehicle::factory()->for(Client::factory())->create(['brand' => 'Peugeot', 'registration_number' => 'EF-456-GH']);

        $this->getJson('/api/v1/vehicles?search=ab123cd')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/vehicles?search=toyota')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/vehicles?search=zimmermann')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/vehicles?search=toyota zimmermann')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/vehicles?search=toyota peugeot')->assertJsonPath('meta.total', 0);
    }

    // --- Modification ---

    public function test_vehicle_keeps_its_own_plate_on_update(): void
    {
        $this->signIn(UserRole::Manager);
        $vehicle = Vehicle::factory()->create(['registration_number' => 'AB-123-CD', 'mileage' => 1000]);

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload($vehicle->client, [
            'registration_number' => 'AB-123-CD',
            'vin' => $vehicle->vin,
            'mileage' => 2000,
        ]))->assertOk()->assertJsonPath('data.mileage', 2000);
    }

    public function test_vehicle_can_be_transferred_to_another_client(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $vehicle = Vehicle::factory()->create();
        $previousOwner = $vehicle->client_id;
        $newOwner = Client::factory()->create();

        $this->putJson("/api/v1/vehicles/{$vehicle->id}", $this->payload($newOwner, [
            'registration_number' => $vehicle->registration_number,
            'vin' => $vehicle->vin,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'year' => $vehicle->year,
            'mileage' => $vehicle->mileage,
        ]))->assertOk()->assertJsonPath('data.client_id', $newOwner->id);

        $log = AuditLog::where('action', 'vehicle.updated')->firstOrFail();
        $this->assertSame($manager->id, $log->user_id);
        $this->assertSame($previousOwner, $log->old_values['client_id']);
        $this->assertSame($newOwner->id, $log->new_values['client_id']);
    }

    // --- Suppression ---

    public function test_admin_can_delete_a_vehicle_without_claims(): void
    {
        $this->signIn(UserRole::Admin);
        $vehicle = Vehicle::factory()->create();

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertNoContent();

        $this->assertSoftDeleted($vehicle);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle.deleted', 'entity_id' => $vehicle->id]);
    }

    public function test_vehicle_with_claims_cannot_be_deleted(): void
    {
        $this->signIn(UserRole::Admin);
        $vehicle = Vehicle::factory()->create();
        Claim::factory()->create(['client_id' => $vehicle->client_id, 'vehicle_id' => $vehicle->id]);

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertConflict();

        $this->assertNotSoftDeleted($vehicle);
    }
}
