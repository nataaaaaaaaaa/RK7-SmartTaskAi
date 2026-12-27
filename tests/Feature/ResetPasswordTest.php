<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * White-box tests for NewPasswordController (Feature 3: Forgot Password, reset step).
 *
 * store() has 5 statements and 1 decision (status == PASSWORD_RESET):
 *   S1 validate, S2 Password::reset, S3 forceFill->save (callback),
 *   S4 event(PasswordReset) (callback), S5 return (ternary, D1).
 *   B1 = reset success (redirect to login), B2 = reset failed (back with error).
 */
class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'new-password-123';

    private function payload(array $override = []): array
    {
        return array_merge([
            'token' => 'some-token',
            'email' => 'user@example.com',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $override);
    }

    public function test_reset_password_form_is_displayed_with_token(): void
    {
        // Arrange
        $this->withoutVite();

        // Act
        $response = $this->get(route('password.reset', ['token' => 'abc123']));

        // Assert
        $response->assertOk();
        $response->assertViewIs('auth.reset-password');
    }

    public function test_password_is_reset_with_valid_token(): void
    {
        // Arrange (Spy: Event::fake records PasswordReset without running listeners)
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create();
        $oldRememberToken = $user->remember_token;
        $token = Password::createToken($user);

        // Act
        $response = $this->post(route('password.store'), $this->payload([
            'token' => $token,
            'email' => $user->email,
        ]));

        // Assert (B1, S3, S4)
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', trans('passwords.reset'));
        $response->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        Event::assertDispatched(PasswordReset::class);
    }

    public function test_invalid_token_returns_error_and_keeps_old_password(): void
    {
        // Arrange
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create();
        $oldHash = $user->password;
        Password::createToken($user);

        // Act
        $response = $this->post(route('password.store'), $this->payload([
            'token' => 'wrong-token',
            'email' => $user->email,
        ]));

        // Assert (B2)
        $response->assertSessionHasErrors(['email' => trans('passwords.token')]);
        $response->assertSessionHasInput('email', $user->email);
        $this->assertSame($oldHash, $user->fresh()->password);
        Event::assertNotDispatched(PasswordReset::class);
    }

    public function test_unregistered_email_returns_error(): void
    {
        // Arrange
        Event::fake([PasswordReset::class]);

        // Act
        $response = $this->post(route('password.store'), $this->payload([
            'email' => 'nobody@example.com',
        ]));

        // Assert (B2)
        $response->assertSessionHasErrors(['email' => trans('passwords.user')]);
        Event::assertNotDispatched(PasswordReset::class);
    }

    public function test_controller_passes_credentials_and_callback_to_password_broker(): void
    {
        // Arrange (Mock: Password::reset must be called once with the 4 credentials and a callback)
        Password::shouldReceive('reset')
            ->once()
            ->withArgs(function (array $credentials, $callback) {
                return $credentials['email'] === 'user@example.com'
                    && $credentials['token'] === 'some-token'
                    && $credentials['password'] === self::NEW_PASSWORD
                    && $credentials['password_confirmation'] === self::NEW_PASSWORD
                    && is_callable($callback);
            })
            ->andReturn(Password::PASSWORD_RESET);

        // Act
        $response = $this->post(route('password.store'), $this->payload());

        // Assert (B1)
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', trans('passwords.reset'));
    }

    public function test_throttled_broker_status_returns_error(): void
    {
        // Arrange (Stub: broker always answers RESET_THROTTLED)
        Password::shouldReceive('reset')->andReturn(Password::RESET_THROTTLED);

        // Act
        $response = $this->post(route('password.store'), $this->payload());

        // Assert (B2)
        $response->assertSessionHasErrors(['email' => trans('passwords.throttled')]);
    }

    public function test_missing_token_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('reset')->never();

        // Act
        $response = $this->post(route('password.store'), $this->payload(['token' => '']));

        // Assert (stops at S1)
        $response->assertSessionHasErrors('token');
    }

    public function test_empty_email_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('reset')->never();

        // Act
        $response = $this->post(route('password.store'), $this->payload(['email' => '']));

        // Assert (stops at S1)
        $response->assertSessionHasErrors('email');
    }

    public function test_short_password_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('reset')->never();

        // Act (7 characters)
        $response = $this->post(route('password.store'), $this->payload([
            'password' => 'abc1234',
            'password_confirmation' => 'abc1234',
        ]));

        // Assert (stops at S1)
        $response->assertSessionHasErrors('password');
    }

    public function test_mismatched_confirmation_fails_validation(): void
    {
        // Arrange
        Password::shouldReceive('reset')->never();

        // Act
        $response = $this->post(route('password.store'), $this->payload([
            'password_confirmation' => 'different-password-1',
        ]));

        // Assert (stops at S1)
        $response->assertSessionHasErrors('password');
    }
}