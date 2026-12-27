<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    private function submit(User $user, array $override = [])
    {
        $data = array_merge([
            'name' => 'Budi Santoso',
            'email' => $user->email,
            'phone' => '081234567890',
        ], $override);

        return $this
            ->actingAs($user)
            ->from('/profile')
            ->patch('/profile', $data);
    }

    public function test_valid_update_saves_data_and_flashes_status(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, [
            'name' => 'Budi Santoso',
            'phone' => '+62 812-3456 (78)',
        ]);

        // Assert
        $response->assertSessionHasNoErrors()
            ->assertRedirect('/profile')
            ->assertSessionHas('status', 'profile-updated');
        $user->refresh();
        $this->assertSame('Budi Santoso', $user->name);
        $this->assertSame('+62 812-3456 (78)', $user->phone);
    }

    public function test_changing_email_resets_verification(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['email' => 'baru@example.com']);

        // Assert
        $response->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('baru@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_keeping_same_email_is_accepted_and_keeps_verification(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['name' => 'Nama Baru']);

        // Assert
        $response->assertSessionHasNoErrors();
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_email_used_by_another_account_is_rejected(): void
    {
        // Arrange
        User::factory()->create(['email' => 'dipakai@example.com']);
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['email' => 'dipakai@example.com']);

        // Assert
        $response->assertSessionHasErrors('email');
        $this->assertNotSame('dipakai@example.com', $user->refresh()->email);
    }

    public function test_empty_name_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['name' => '']);

        // Assert
        $response->assertSessionHasErrors('name');
    }

    public function test_name_of_255_characters_is_accepted(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['name' => str_repeat('a', 255)]);

        // Assert
        $response->assertSessionHasNoErrors();
    }

    public function test_name_of_256_characters_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['name' => str_repeat('a', 256)]);

        // Assert
        $response->assertSessionHasErrors('name');
    }

    public function test_email_with_invalid_format_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['email' => 'bukan-email']);

        // Assert
        $response->assertSessionHasErrors('email');
    }

    public function test_email_with_uppercase_letters_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['email' => 'Budi@Example.com']);

        // Assert
        $response->assertSessionHasErrors('email');
    }

    public function test_phone_with_invalid_characters_is_rejected_with_custom_message(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['phone' => 'abc123']);

        // Assert
        $response->assertSessionHasErrors([
            'phone' => 'Nomor telepon hanya boleh berisi angka dan tanda + - ( ).',
        ]);
    }

    public function test_phone_of_20_characters_is_accepted(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['phone' => str_repeat('1', 20)]);

        // Assert
        $response->assertSessionHasNoErrors();
    }

    public function test_phone_of_21_characters_is_rejected(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->submit($user, ['phone' => str_repeat('1', 21)]);

        // Assert
        $response->assertSessionHasErrors('phone');
    }

    public function test_empty_phone_is_accepted_and_saved_as_null(): void
    {
        // Arrange
        $user = User::factory()->create(['phone' => '081234567890']);

        // Act
        $response = $this->submit($user, ['phone' => '']);

        // Assert
        $response->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->phone);
    }

    public function test_guest_cannot_update_profile(): void
    {
        // Act
        $response = $this->patch('/profile', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
        ]);

        // Assert
        $response->assertRedirect('/login');
    }
}