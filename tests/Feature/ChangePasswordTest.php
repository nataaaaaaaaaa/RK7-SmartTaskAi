<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private function submit(User $user, array $data)
    {
        return $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', $data);
    }

    public function test_valid_change_hashes_new_password_and_flashes_status(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'password',
            'password' => 'Baru1234',
            'password_confirmation' => 'Baru1234',
        ]);

        // Assert
        $response->assertSessionHasNoErrors()
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'password-updated');
        $user->refresh();
        $this->assertTrue(Hash::check('Baru1234', $user->password));
        $this->assertFalse(Hash::check('password', $user->password));
    }

    public function test_new_password_of_exactly_8_characters_is_accepted(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'password',
            'password' => 'Abcd1234',
            'password_confirmation' => 'Abcd1234',
        ]);

        // Assert
        $response->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Abcd1234', $user->refresh()->password));
    }

    public function test_new_password_of_7_characters_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'password',
            'password' => 'Abcd123',
            'password_confirmation' => 'Abcd123',
        ]);

        // Assert
        $response->assertSessionHasErrorsIn('updatePassword', 'password')
            ->assertRedirect('/profile');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'salah-total',
            'password' => 'Baru1234',
            'password_confirmation' => 'Baru1234',
        ]);

        // Assert
        $response->assertSessionHasErrorsIn('updatePassword', 'current_password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_empty_current_password_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => '',
            'password' => 'Baru1234',
            'password_confirmation' => 'Baru1234',
        ]);

        // Assert
        $response->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }

    public function test_empty_new_password_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'password',
            'password' => '',
            'password_confirmation' => '',
        ]);

        // Assert
        $response->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_mismatched_confirmation_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'current_password' => 'password',
            'password' => 'Baru1234',
            'password_confirmation' => 'Beda1234',
        ]);

        // Assert
        $response->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_guest_cannot_change_password(): void
    {
        // Act
        $response = $this->put('/password', [
            'current_password' => 'password',
            'password' => 'Baru1234',
            'password_confirmation' => 'Baru1234',
        ]);

        // Assert
        $response->assertRedirect('/login');
    }
}