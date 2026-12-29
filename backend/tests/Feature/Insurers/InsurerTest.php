<?php

namespace Tests\Feature\Insurers;

use App\Enums\UserRole;
use App\Models\Insurer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class InsurerTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    /** @return array<string, array{UserRole}> */
    public static function staffRoles(): array
    {
        return ['admin' => [UserRole::Admin], 'gestionnaire' => [UserRole::Manager], 'superviseur' => [UserRole::Supervisor]];
    }

    public function test_guest_cannot_list_insurers(): void
    {
        $this->getJson('/api/v1/insurers')->assertUnauthorized();
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_list_insurers_sorted_by_name(UserRole $role): void
    {
        $this->signIn($role);
        Insurer::factory()->create(['name' => 'Zeta Assurances', 'code' => 'ZETA']);
        Insurer::factory()->create(['name' => 'Alpha Assurances', 'code' => 'ALPHA']);

        $this->getJson('/api/v1/insurers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'ALPHA')
            ->assertJsonPath('data.1.code', 'ZETA');
    }

    public function test_experts_cannot_list_insurers(): void
    {
        $this->signInAsExpert();

        $this->getJson('/api/v1/insurers')->assertForbidden();
    }
}