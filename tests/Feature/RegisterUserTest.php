<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegisterUserTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name'                  => 'Budi Santoso',
            'email'                 => 'budi@example.com',
            'phone'                 => '+62 812-3456-7890',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    public function test_registration_form_is_displayed(): void
    {
        // Arrange
        $this->withoutVite();

        // Act
        $response = $this->get('/register');

        // Assert
        $response->assertStatus(200);
    }

    public function test_valid_registration_creates_user_logs_in_and_redirects_to_dashboard(): void
    {
        // Arrange
        // Spy/Fake: only the Registered event is faked, so model events still work
        Event::fake([Registered::class]);

        // Act
        $response = $this->post('/register', $this->payload());

        // Assert
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        $user = User::where('email', 'budi@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('+62 812-3456-7890', $user->phone);
        $this->assertTrue(Hash::check('password123', $user->password));
        Event::assertDispatched(Registered::class);
    }

    public function test_registration_without_phone_saves_null_phone(): void
    {
        // Arrange
        $data = $this->payload(['phone' => null]);

        // Act
        $this->post('/register', $data);

        // Assert
        $this->assertDatabaseHas('users', ['email' => 'budi@example.com', 'phone' => null]);
    }

    public function test_registration_requires_name(): void
    {
        // Arrange
        $data = $this->payload(['name' => '']);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('name');
        $this->assertGuest();
    }

    public function test_registration_rejects_name_longer_than_255_characters(): void
    {
        // Arrange
        $data = $this->payload(['name' => str_repeat('a', 256)]);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('name');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_email_that_is_already_registered(): void
    {
        // Arrange
        User::factory()->create(['email' => 'budi@example.com']);
        $data = $this->payload();

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_email_with_uppercase_letters(): void
    {
        // Arrange
        $data = $this->payload(['email' => 'Budi@Example.com']);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_phone_with_invalid_characters(): void
    {
        // Arrange
        $data = $this->payload(['phone' => 'abc123']);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors(['phone' => 'Nomor telepon hanya boleh berisi angka dan tanda + - ( ).']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_phone_longer_than_20_characters(): void
    {
        // Arrange
        $data = $this->payload(['phone' => str_repeat('1', 21)]);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_password_shorter_than_8_characters(): void
    {
        // Arrange
        $data = $this->payload(['password' => 'abc1234', 'password_confirmation' => 'abc1234']);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        // Arrange
        $data = $this->payload(['password_confirmation' => 'password456']);

        // Act
        $response = $this->post('/register', $data);

        // Assert
        $response->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }
}