<?php

namespace Tests\Feature\Notifications;

use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;
use App\Notifications\ClaimNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsIn;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase, SignsIn;

    private function notify(User $user, NotificationType $type = NotificationType::ReportValidated): void
    {
        $user->notify(ClaimNotification::for($type, Claim::factory()->create()));
    }

    public function test_guest_cannot_list_notifications(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }

    public function test_user_only_sees_their_own_notifications(): void
    {
        $user = $this->signIn(UserRole::Manager);
        $this->notify($user);
        $this->notify($user, NotificationType::ReportSubmitted);
        $this->notify(User::factory()->manager()->create());

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 2)
            ->assertJsonStructure(['data' => [['id', 'type', 'claim_id', 'claim_number', 'message', 'read_at', 'created_at']]]);
    }

    public function test_notifications_can_be_filtered_and_marked_as_read(): void
    {
        $user = $this->signIn(UserRole::Manager);
        $this->notify($user);
        $this->notify($user);
        $id = $user->notifications()->first()->id;

        $this->postJson("/api/v1/notifications/{$id}/read")
            ->assertOk()
            ->assertJsonPath('data.read_at', fn ($value) => $value !== null);

        $this->getJson('/api/v1/notifications?unread=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('unread_count', 1);
    }

    public function test_all_notifications_can_be_marked_as_read(): void
    {
        $user = $this->signIn(UserRole::Manager);
        $this->notify($user);
        $this->notify($user);

        $this->postJson('/api/v1/notifications/read-all')->assertNoContent();

        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
    }

    public function test_a_notification_of_another_user_cannot_be_read(): void
    {
        $other = User::factory()->manager()->create();
        $this->notify($other);
        $this->signIn(UserRole::Manager);

        $this->postJson('/api/v1/notifications/'.$other->notifications()->first()->id.'/read')->assertNotFound();

        $this->assertNull($other->notifications()->first()->read_at);
    }

    public function test_notifications_carry_the_claim_number_and_no_personal_data(): void
    {
        $user = $this->signIn(UserRole::Manager);
        $claim = Claim::factory()->create();
        $user->notify(ClaimNotification::for(NotificationType::ClaimOverdue, $claim));

        $data = $user->notifications()->first()->data;

        $this->assertSame($claim->claim_number, $data['claim_number']);
        $this->assertSame(['type', 'claim_id', 'claim_number', 'message'], array_keys($data));
    }
}