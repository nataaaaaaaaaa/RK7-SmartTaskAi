<?php

namespace Tests\Unit;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoginRequestTest extends TestCase
{
    private const KEY = 'karyawan@example.com|127.0.0.1';

    private function makeRequest(array $input = []): LoginRequest
    {
        return LoginRequest::create('/login', 'POST', array_merge([
            'email'    => 'Karyawan@Example.com',
            'password' => 'rahasia123',
        ], $input));
    }

    // ---------- authorize() and rules() ----------

    public function test_request_is_always_authorized(): void
    {
        // Arrange
        $request = $this->makeRequest();

        // Act
        $result = $request->authorize();

        // Assert
        $this->assertTrue($result);
    }

    public function test_rules_reject_an_email_with_invalid_format(): void
    {
        // Arrange
        $data = ['email' => 'bukan-email', 'password' => 'rahasia123'];

        // Act
        $validator = Validator::make($data, $this->makeRequest()->rules());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('email', $validator->errors()->toArray());
    }

    public function test_rules_reject_an_empty_password(): void
    {
        // Arrange
        $data = ['email' => 'karyawan@example.com', 'password' => ''];

        // Act
        $validator = Validator::make($data, $this->makeRequest()->rules());

        // Assert
        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('password', $validator->errors()->toArray());
    }

    public function test_rules_accept_valid_email_and_password(): void
    {
        // Arrange
        $data = ['email' => 'karyawan@example.com', 'password' => 'rahasia123'];

        // Act
        $validator = Validator::make($data, $this->makeRequest()->rules());

        // Assert
        $this->assertFalse($validator->fails());
    }

    // ---------- throttleKey() ----------

    public function test_throttle_key_combines_lowercase_email_and_ip(): void
    {
        // Arrange
        $request = $this->makeRequest(['email' => 'Karyawan@Example.com']);

        // Act
        $key = $request->throttleKey();

        // Assert
        $this->assertSame(self::KEY, $key);
    }

    // ---------- authenticate() ----------

    public function test_authenticate_clears_rate_limiter_when_credentials_are_valid(): void
    {
        // Arrange
        // Mock: not rate limited, credentials accepted, counter cleared, no failed attempt recorded
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with(self::KEY, 5)->andReturn(false);
        Auth::shouldReceive('attempt')
            ->once()
            ->with(['email' => 'Karyawan@Example.com', 'password' => 'rahasia123'], false)
            ->andReturn(true);
        RateLimiter::shouldReceive('clear')->once()->with(self::KEY);
        RateLimiter::shouldReceive('hit')->never();

        // Act
        $this->makeRequest()->authenticate();

        // Assert (expectations above are verified when the test ends)
        $this->addToAssertionCount(1);
    }

    public function test_authenticate_records_failed_attempt_and_throws_when_credentials_are_invalid(): void
    {
        // Arrange
        // Mock: credentials rejected, so one failed attempt must be recorded and the counter must not be cleared
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with(self::KEY, 5)->andReturn(false);
        Auth::shouldReceive('attempt')->once()->andReturn(false);
        RateLimiter::shouldReceive('hit')->once()->with(self::KEY);
        RateLimiter::shouldReceive('clear')->never();

        // Act
        try {
            $this->makeRequest()->authenticate();
            $this->fail('ValidationException was not thrown.');
        } catch (ValidationException $e) {
            // Assert
            $this->assertSame(trans('auth.failed'), $e->errors()['email'][0]);
        }
    }

    // ---------- ensureIsNotRateLimited() ----------

    public function test_rate_limit_check_passes_without_lockout_event_when_attempts_are_below_limit(): void
    {
        // Arrange
        // Spy/Fake: Event::fake() records every dispatched event
        Event::fake();
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with(self::KEY, 5)->andReturn(false);

        // Act
        $this->makeRequest()->ensureIsNotRateLimited();

        // Assert
        Event::assertNotDispatched(Lockout::class);
    }

    public function test_rate_limit_check_dispatches_lockout_and_throws_when_limit_is_reached(): void
    {
        // Arrange
        Event::fake();
        RateLimiter::shouldReceive('tooManyAttempts')->once()->with(self::KEY, 5)->andReturn(true);
        RateLimiter::shouldReceive('availableIn')->once()->with(self::KEY)->andReturn(75);

        // Act
        try {
            $this->makeRequest()->ensureIsNotRateLimited();
            $this->fail('ValidationException was not thrown.');
        } catch (ValidationException $e) {
            // Assert
            $expected = trans('auth.throttle', ['seconds' => 75, 'minutes' => ceil(75 / 60)]);
            $this->assertSame($expected, $e->errors()['email'][0]);
            Event::assertDispatched(Lockout::class);
        }
    }
}