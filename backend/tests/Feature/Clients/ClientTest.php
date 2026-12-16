<?php

namespace Tests\Feature\Clients;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Client;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function readerRoles(): array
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

    /** @return array<string, array{UserRole}> */
    public static function nonAdminRoles(): array
    {
        return ['gestionnaire' => [UserRole::Manager], 'superviseur' => [UserRole::Supervisor], 'expert' => [UserRole::Expert]];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Camille',
            'last_name' => 'Durand',
            'email' => 'Camille.Durand@Example.test',
            'phone' => '06 12 34 56 78',
            'address' => '12 rue des Lilas',
            'postal_code' => '25200',
            'city' => 'Montbéliard',
        ], $overrides);
    }

    // --- Autorisations ---

    public function test_guest_cannot_list_clients(): void
    {
        $this->getJson('/api/v1/clients')->assertUnauthorized();
    }

    #[DataProvider('readerRoles')]
    public function test_readers_can_list_clients(UserRole $role): void
    {
        $this->signIn($role);
        Client::factory()->count(2)->create();

        $this->getJson('/api/v1/clients')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_experts_cannot_browse_the_client_registry(): void
    {
        $this->signIn(UserRole::Expert);
        $client = Client::factory()->create();

        $this->getJson('/api/v1/clients')->assertForbidden();
        $this->getJson("/api/v1/clients/{$client->id}")->assertForbidden();
    }

    #[DataProvider('writerRoles')]
    public function test_writers_can_create_clients(UserRole $role): void
    {
        $this->signIn($role);

        $this->postJson('/api/v1/clients', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.last_name', 'Durand')
            ->assertJsonPath('data.email', 'camille.durand@example.test');
    }

    #[DataProvider('nonWriterRoles')]
    public function test_non_writers_cannot_create_clients(UserRole $role): void
    {
        $this->signIn($role);

        $this->postJson('/api/v1/clients', $this->payload())->assertForbidden();

        $this->assertDatabaseCount('clients', 0);
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admins_can_delete_clients(UserRole $role): void
    {
        $this->signIn($role);
        $client = Client::factory()->create();

        $this->deleteJson("/api/v1/clients/{$client->id}")->assertForbidden();

        $this->assertNotSoftDeleted($client);
    }

    // --- Création ---

    public function test_client_numbers_are_generated_sequentially(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/clients', $this->payload())->assertJsonPath('data.client_number', 'CLI-000001');
        $this->postJson('/api/v1/clients', $this->payload(['last_name' => 'Martin']))->assertJsonPath('data.client_number', 'CLI-000002');
    }

    public function test_client_number_cannot_be_chosen_by_the_caller(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/clients', $this->payload(['client_number' => 'HACK-1']))
            ->assertCreated()
            ->assertJsonPath('data.client_number', 'CLI-000001');
    }

    public function test_names_are_required(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/clients', ['city' => 'Belfort'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'last_name']);
    }

    public function test_email_and_phone_must_be_valid(): void
    {
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/clients', $this->payload(['email' => 'not-an-email', 'phone' => 'abc']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_creation_is_audited_without_personal_data(): void
    {
        $manager = $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/clients', $this->payload())->assertCreated();

        $log = AuditLog::where('action', 'client.created')->firstOrFail();
        $this->assertSame($manager->id, $log->user_id);
        $this->assertSame(['client_number' => 'CLI-000001'], $log->new_values);
    }

    // --- Recherche, tri, pagination ---

    public function test_search_matches_every_word(): void
    {
        $this->signIn(UserRole::Manager);
        Client::factory()->create(['first_name' => 'Jean', 'last_name' => 'Dupont']);
        Client::factory()->create(['first_name' => 'Jeanne', 'last_name' => 'Martin']);
        Client::factory()->create(['first_name' => 'Paul', 'last_name' => 'Dupont']);

        $this->getJson('/api/v1/clients?search=jean dupont')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.first_name', 'Jean');
    }

    public function test_search_finds_a_client_by_vehicle_plate_ignoring_hyphens(): void
    {
        $this->signIn(UserRole::Manager);
        $owner = Client::factory()->create();
        Vehicle::factory()->for($owner)->create(['registration_number' => 'AB-123-CD']);
        Vehicle::factory()->for(Client::factory())->create(['registration_number' => 'ZZ-999-ZZ']);

        $this->getJson('/api/v1/clients?search=ab123cd')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $owner->id);
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->signIn(UserRole::Manager);
        Client::factory()->count(3)->create();

        $this->getJson('/api/v1/clients?search=%')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_list_supports_sorting_pagination_and_vehicle_count(): void
    {
        $this->signIn(UserRole::Manager);
        foreach (['Adam', 'Bernard', 'Chevalier', 'Dubois', 'Egret'] as $name) {
            Client::factory()->create(['last_name' => $name]);
        }
        Vehicle::factory()->count(2)->for(Client::where('last_name', 'Egret')->first())->create();

        $this->getJson('/api/v1/clients?sort=last_name&direction=desc&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('data.0.last_name', 'Egret')
            ->assertJsonPath('data.0.vehicles_count', 2);
    }

    public function test_sort_column_is_restricted(): void
    {
        $this->signIn(UserRole::Manager);

        $this->getJson('/api/v1/clients?sort=password')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    // --- Détail et modification ---

    public function test_show_includes_the_vehicles(): void
    {
        $this->signIn(UserRole::Supervisor);
        $client = Client::factory()->create();
        Vehicle::factory()->count(2)->for($client)->create();

        $this->getJson("/api/v1/clients/{$client->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.vehicles')
            ->assertJsonPath('data.vehicles_count', 2);
    }

    public function test_unknown_client_returns_404(): void
    {
        $this->signIn(UserRole::Manager);

        $this->getJson('/api/v1/clients/999999')->assertNotFound();
    }

    public function test_manager_can_update_a_client_and_audit_keeps_only_field_names(): void
    {
        $manager = $this->signIn(UserRole::Manager);
        $client = Client::factory()->create(['city' => 'Belfort']);

        $this->putJson("/api/v1/clients/{$client->id}", $this->payload([
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'email' => $client->email,
            'phone' => $client->phone,
            'address' => $client->address,
            'postal_code' => $client->postal_code,
            'city' => 'Sochaux',
        ]))->assertOk()->assertJsonPath('data.city', 'Sochaux');

        $log = AuditLog::where('action', 'client.updated')->firstOrFail();
        $this->assertSame($manager->id, $log->user_id);
        $this->assertSame(['city'], $log->new_values['changed_fields']);
        $this->assertStringNotContainsString('Sochaux', json_encode($log->new_values));
    }

    // --- Suppression ---

    public function test_admin_can_delete_a_client_without_claims_and_its_vehicles(): void
    {
        $this->signIn(UserRole::Admin);
        $client = Client::factory()->create();
        $vehicle = Vehicle::factory()->for($client)->create();

        $this->deleteJson("/api/v1/clients/{$client->id}")->assertNoContent();

        $this->assertSoftDeleted($client);
        $this->assertSoftDeleted($vehicle);
        $this->assertDatabaseHas('audit_logs', ['action' => 'client.deleted', 'entity_id' => $client->id]);
    }

    public function test_client_with_claims_cannot_be_deleted(): void
    {
        $this->signIn(UserRole::Admin);
        $client = Client::factory()->create();
        $vehicle = Vehicle::factory()->for($client)->create();
        Claim::factory()->create(['client_id' => $client->id, 'vehicle_id' => $vehicle->id]);

        $this->deleteJson("/api/v1/clients/{$client->id}")
            ->assertConflict()
            ->assertJsonPath('message', 'Ce client a des sinistres : il ne peut pas être supprimé.');

        $this->assertNotSoftDeleted($client);
        $this->assertNotSoftDeleted($vehicle);
    }
}
