<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Client;
use App\Models\Vehicle;
use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\ClaimStatusHistory;
use App\Models\Assignment;
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_user_per_role_and_three_experts(): void
    {
        $this->seed();

        foreach (UserRole::cases() as $role) {
            $this->assertTrue(User::where('role', $role)->exists(), "Aucun utilisateur {$role->value}");
        }

        $this->assertSame(3, Expert::count());
        $this->assertSame(3, User::where('role', UserRole::Expert)->count());
    }

    public function test_expert_belongs_to_an_expert_user(): void
    {
        $expert = Expert::factory()->create();

        $this->assertSame(UserRole::Expert, $expert->user->role);
        $this->assertTrue($expert->user->expert->is($expert));
    }
    public function test_seeder_creates_demo_clients_with_vehicles(): void
    {
        $this->seed();

        $this->assertSame(15, Client::count());
        $this->assertGreaterThanOrEqual(15, Vehicle::count());
        $this->assertSame('CLI-000001', Client::orderBy('id')->first()->client_number);
    }
    public function test_seeder_creates_demo_claims_with_a_consistent_history(): void
    {
        $this->seed();

        $this->assertSame(12, Claim::count());
        $this->assertSame(4, Claim::where('status', ClaimStatus::Declared->value)->count());
        $this->assertSame(4, Claim::where('status', ClaimStatus::UnderAnalysis->value)->count());
        $this->assertSame(1, Claim::where('status', ClaimStatus::AwaitingExpertise->value)->count());
        $this->assertSame(1, Claim::where('status', ClaimStatus::ExpertiseScheduled->value)->count());
        $this->assertSame(1, Claim::where('status', ClaimStatus::ExpertiseInProgress->value)->count());
        $this->assertSame(1, Claim::where('status', ClaimStatus::Cancelled->value)->count());
        $this->assertSame(12, ClaimStatusHistory::whereNull('previous_status')->count());
        $this->assertSame(2, Assignment::count());
        $this->assertSame('CLM-'.now()->year.'-000001', Claim::orderBy('id')->first()->claim_number);
    }
}
