<?php

namespace Tests\Feature\Console;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotifyOverdueClaimsTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function overdueClaim(array $overrides = []): Claim
    {
        return Claim::factory()->create(array_merge([
            'status' => ClaimStatus::UnderAnalysis,
            'due_at' => now()->subDays(2),
        ], $overrides));
    }

    public function test_the_manager_is_notified_once_per_overdue_date(): void
    {
        $claim = $this->overdueClaim();

        $this->artisan('claims:notify-overdue')
            ->expectsOutput('1 dossier(s) en retard signalé(s).')
            ->assertSuccessful();

        $notification = $claim->manager->notifications()->first();
        $this->assertSame('claim_overdue', $notification->data['type']);
        $this->assertSame($claim->claim_number, $notification->data['claim_number']);
        $this->assertTrue($claim->fresh()->overdue_notified_for->equalTo($claim->fresh()->due_at));

        // Un second passage ne renvoie rien
        $this->artisan('claims:notify-overdue')->expectsOutput('0 dossier(s) en retard signalé(s).');
        $this->assertSame(1, $claim->manager->notifications()->count());

        // Une échéance repoussée puis dépassée à nouveau est signalée de nouveau
        $claim->forceFill(['due_at' => now()->subDay()])->save();
        $this->artisan('claims:notify-overdue')->expectsOutput('1 dossier(s) en retard signalé(s).');
        $this->assertSame(2, $claim->manager->notifications()->count());
    }

    public function test_only_open_overdue_claims_are_notified(): void
    {
        $this->overdueClaim(['status' => ClaimStatus::Closed]);
        $this->overdueClaim(['status' => ClaimStatus::Cancelled]);
        $this->overdueClaim(['status' => ClaimStatus::Closed, 'archived_at' => now()]);
        $this->overdueClaim(['due_at' => now()->addDays(3)]);
        $this->overdueClaim(['due_at' => null]);

        $this->artisan('claims:notify-overdue')->expectsOutput('0 dossier(s) en retard signalé(s).');

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_administrators_are_notified_when_the_manager_is_inactive(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveManager = User::factory()->manager()->inactive()->create();
        $this->overdueClaim(['manager_id' => $inactiveManager->id]);

        $this->artisan('claims:notify-overdue')->expectsOutput('1 dossier(s) en retard signalé(s).');

        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(0, $inactiveManager->notifications()->count());
    }
}