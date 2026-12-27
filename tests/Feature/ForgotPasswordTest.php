<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * White-box tests for PasswordResetLinkController (Feature 3: Forgot Password).
 *
 * store() has 3 statements and 1 decision (status == RESET_LINK_SENT):
 *   S1 validate, S2 Password::sendResetLink, S3 return (ternary, D1).
 *   B1 = link sent, B2 = link not sent.
 */
class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_form_is_displayed(): void
    {
        // Arrange
        $this->withoutVite();

        // Act
        $response = $this->get(route('password.request'));

        // Assert
        $response->assertOk();
        $response->assertViewIs('auth.forgot-password');
    }

    public function test_reset_link_is_sent_for_registered_email(): void
    {
        // Arrange (Spy: Notification::fake records notifications instead of sending)
        Notification::fake();
        $user = User::factory()->create();

        // Act
        $response = $this->post(route('password.email'), ['email' => $user->email]);

        // Assert (B1)
        $response->assertSessionHas('status', trans('passwords.sent'));
        $response->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unregistered_email_returns_error_and_keeps_input(): void
    {
        // Arrange
        Notification::fake();

        // Act
        $response = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com']);

        // Assert (B2)
        $response->assertSessionHasErrors(['email' => trans('passwords.user')]);
        $response->assertSessionHasInput('email', 'nobody@example.com');
        Notification::assertNothingSent();
    }

    public function test_throttled_request_returns_throttle_error(): void
    {
        // Arrange (Mock: Password facade replaced, verified to be called exactly once)
        Password::shouldReceive('sendResetLink')
            ->once()
            ->with(['email' => 'user@example.com'])
            ->andReturn(Password::RESET_THROTTLED);

        // Act
        $response = $this->post(route('password.email'), ['email' => 'user@example.com']);

        // Assert (B2)
        $response->assertSessionHasErrors(['email' => trans('passwords.throttled')]);
    }

    public function test_sent_status_from_broker_flashes_status_message(): void
    {
        // Arrange (Stub: broker always answers RESET_LINK_SENT)
        Password::shouldReceive('sendResetLink')->andReturn(Password::RESET_LINK_SENT);

        // Act
        $response = $this->post(route('password.email'), ['email' => 'user@example.com']);

        // Assert (B1)
        $response->assertSessionHas('status', trans('passwords.sent'));
        $response->assertSessionHasNoErrors();
    }

    public function test_empty_email_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('sendResetLink')->never();

        // Act
        $response = $this->post(route('password.email'), ['email' => '']);

        // Assert (stops at S1)
        $response->assertSessionHasErrors('email');
    }

    public function test_invalid_email_format_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('sendResetLink')->never();

        // Act
        $response = $this->post(route('password.email'), ['email' => 'not-an-email']);

        // Assert (stops at S1)
        $response->assertSessionHasErrors('email');
    }
}