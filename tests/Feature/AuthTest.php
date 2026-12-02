<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_register_and_receives_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'city' => 'Lagos',
            'phone' => '08030000000',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'name', 'email']]]);

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
        $this->assertDatabaseHas('notification_preferences', ['user_id' => $response->json('data.user.id')]);
    }

    public function test_registration_validates_unique_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada Obi',
            'email' => 'taken@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('email');
    }

    public function test_login_rejects_wrong_credentials(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ada@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_login_returns_a_token_and_current_user(): void
    {
        User::factory()->create([
            'email' => 'ada@example.com',
            'password' => 'secret-password',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'ada@example.com',
            'password' => 'secret-password',
        ])->assertOk();

        $token = $login->json('data.token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'ada@example.com');
    }

    public function test_protected_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/cart')->assertUnauthorized();
        $this->getJson('/api/v1/orders')->assertUnauthorized();
    }

    public function test_registration_emails_a_four_digit_verification_code(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada Obi',
            'email' => 'ada@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertCreated()
            ->assertJsonPath('data.email_verification_sent', true);

        $user = User::query()->where('email', 'ada@example.com')->firstOrFail();

        $this->assertNotNull($user->email_verification_code_hash);
        $this->assertNotNull($user->email_verification_expires_at);

        Notification::assertSentTo($user, VerifyEmailNotification::class, function ($notification) use ($user): bool {
            $mail = $notification->toMail($user);

            $this->assertSame('emails.verify-email', $mail->view);
            $this->assertMatchesRegularExpression('/^\d{4}$/', $mail->viewData['code']);
            $this->assertSame(15, $mail->viewData['expiresInMinutes']);

            return true;
        });
    }

    public function test_email_verification_accepts_the_emailed_code_once(): void
    {
        $user = User::factory()->create([
            'password' => 'secret-password',
            'email_verified_at' => null,
        ]);
        $user->forceFill([
            'email_verification_code_hash' => hash('sha256', '4829'),
            'email_verification_expires_at' => now()->addMinutes(10),
        ])->save();

        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/email/verify-code', ['code' => '1111'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertNull($user->fresh()->email_verified_at);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/email/verify-code', ['code' => '4829'])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);

        $verified = $user->fresh();
        $this->assertNotNull($verified->email_verified_at);
        $this->assertNull($verified->email_verification_code_hash);
    }

    public function test_expired_email_verification_codes_are_rejected(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
            'email_verification_code_hash' => hash('sha256', '4829'),
            'email_verification_expires_at' => now()->subMinute(),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/email/verify-code', ['code' => '4829'])
            ->assertStatus(422);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_code_can_be_resent(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email_verified_at' => null]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk();

        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertNotNull($user->fresh()->email_verification_code_hash);
    }

    public function test_password_reset_email_links_to_the_frontend(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ada@example.com'])
            ->assertOk()
            ->assertJsonPath('success', true);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user): bool {
            $mail = $notification->toMail($user);

            $this->assertSame('emails.reset-password', $mail->view);
            $this->assertStringContainsString('/auth/reset?token=', $mail->viewData['resetUrl']);

            return true;
        });
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
