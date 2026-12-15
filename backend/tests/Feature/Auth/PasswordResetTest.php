<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const FORGOT_URL = '/api/v1/auth/forgot-password';

    private const RESET_URL = '/api/v1/auth/reset-password';

    private const NEW_PASSWORD = 'N3w-Str0ng-Passw0rd';

    /** @param array<string, mixed> $overrides */
    private function resetPayload(User $user, string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    // --- Demande de réinitialisation ---

    public function test_reset_link_is_sent_to_an_active_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_reset_link_points_to_the_frontend(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertOk();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.url').'/reset-password?')
                && str_contains($url, 'token='.$notification->token)
                && str_contains($url, urlencode($user->email));
        });
    }

    public function test_response_is_identical_for_known_and_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson(self::FORGOT_URL, ['email' => $user->email]);
        $unknown = $this->postJson(self::FORGOT_URL, ['email' => 'nobody@example.test']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json('message'), $unknown->json('message'));
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        Notification::assertCount(1);
    }

    public function test_no_email_is_sent_to_an_inactive_user(): void
    {
        Notification::fake();
        $user = User::factory()->inactive()->create();

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertOk();
        }

        $this->postJson(self::FORGOT_URL, ['email' => $user->email])->assertTooManyRequests();
    }

    // --- Réinitialisation ---

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token))->assertOk();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_reset',
            'user_id' => $user->id,
            'entity_id' => $user->id,
        ]);

        // Le nouveau mot de passe fonctionne à la connexion
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])
            ->assertOk();
    }

    public function test_reset_token_can_only_be_used_once(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token))->assertOk();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token, [
            'password' => 'An0ther-Str0ng-Passw0rd',
            'password_confirmation' => 'An0ther-Str0ng-Passw0rd',
        ]))->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_invalid_token_is_refused(): void
    {
        $user = User::factory()->create();
        $oldHash = $user->password;

        $this->postJson(self::RESET_URL, $this->resetPayload($user, 'not-a-real-token'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame($oldHash, $user->fresh()->password);
    }

    public function test_expired_token_is_refused(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->travel(2)->hours();

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_unknown_email_gets_the_same_error_as_an_invalid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $invalidToken = $this->postJson(self::RESET_URL, $this->resetPayload($user, 'wrong-token'));
        $unknownEmail = $this->postJson(self::RESET_URL, $this->resetPayload($user, $token, ['email' => 'nobody@example.test']));

        $this->assertSame($invalidToken->json('errors'), $unknownEmail->json('errors'));
    }

    public function test_inactive_user_cannot_reset_a_password(): void
    {
        $user = User::factory()->inactive()->create();
        $token = Password::createToken($user);
        $oldHash = $user->password;

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame($oldHash, $user->fresh()->password);
    }

    public function test_weak_password_is_refused(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token, [
            'password' => 'short',
            'password_confirmation' => 'short',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_password_confirmation_must_match(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token, [
            'password_confirmation' => 'Different-Passw0rd-2026',
        ]))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_reset_revokes_api_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('integration');
        $token = Password::createToken($user);

        $this->postJson(self::RESET_URL, $this->resetPayload($user, $token))->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}