<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_sixth_login_attempt_is_blocked_even_with_the_correct_password(): void
    {
        // Arrange
        $user = User::factory()->create(['email' => 'karyawan@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password-salah']);
        }

        // Act
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        // Assert
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}