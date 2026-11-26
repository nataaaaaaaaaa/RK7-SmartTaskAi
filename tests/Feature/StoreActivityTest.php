<?php

namespace Tests\Feature;

use App\Models\ActivityPhoto;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'report.cutoff_hour'   => 10,
            'report.max_photos'    => 5,
            'report.max_photo_kb'  => 10240,
        ]);

        // Fake clock: 2026-11-18 12:00, so the current report date is 2026-11-18
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', config('app.timezone')));

        // Fake storage: photos are written to an in-memory/temporary disk
        Storage::fake('public');

        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function post_activity(array $overrides = [])
    {
        $payload = array_merge([
            'date'        => '2026-11-18',
            'title'       => 'Rapat koordinasi',
            'description' => 'Membahas target mingguan',
            'photos'      => [UploadedFile::fake()->image('foto1.jpg')],
        ], $overrides);

        return $this->actingAs($this->user)
            ->from('/kegiatan')
            ->post(route('activities.store'), $payload);
    }

    public function test_store_saves_activity_and_photo_then_redirects_with_success(): void
    {
        // Arrange
        // (user, fake clock and fake storage are prepared in setUp)

        // Act
        $response = $this->post_activity();

        // Assert
        $response->assertRedirect(route('dashboard', ['date' => '2026-11-18']));
        $response->assertSessionHas('success', 'Kegiatan berhasil ditambahkan.');
        $this->assertDatabaseHas('activities', ['title' => 'Rapat koordinasi', 'description' => 'Membahas target mingguan']);
        $this->assertDatabaseCount('activity_photos', 1);
        Storage::disk('public')->assertExists(ActivityPhoto::first()->path);
    }

    public function test_store_saves_null_description_when_description_is_omitted(): void
    {
        // Arrange
        $payload = ['description' => null];

        // Act
        $this->post_activity($payload);

        // Assert
        $this->assertDatabaseHas('activities', ['title' => 'Rapat koordinasi', 'description' => null]);
    }

    public function test_store_saves_every_uploaded_photo(): void
    {
        // Arrange
        $photos = [
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.png'),
            UploadedFile::fake()->image('c.webp'),
        ];

        // Act
        $this->post_activity(['photos' => $photos]);

        // Assert
        $this->assertDatabaseCount('activity_photos', 3);
    }

    public function test_store_rejects_future_report_date_with_422(): void
    {
        // Arrange (current report date is 2026-11-18, so 2026-11-19 is in the future)
        $payload = ['date' => '2026-11-19'];

        // Act
        $response = $this->post_activity($payload);

        // Assert
        $response->assertStatus(422);
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_store_rejects_activity_on_locked_report(): void
    {
        // Arrange
        // Report 2026-11-17 was submitted and its deadline (2026-11-18 10:00) has passed.
        // The date is inserted as a plain 'Y-m-d' string to mimic a MySQL DATE column.
        DB::table('daily_reports')->insert([
            'user_id'      => $this->user->id,
            'report_date'  => '2026-11-17',
            'submitted_at' => '2026-11-18 08:00:00',
            'is_late'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Act
        $response = $this->post_activity(['date' => '2026-11-17']);

        // Assert
        $response->assertSessionHasErrors();
        $this->assertSame(
            'Laporan ini sudah melewati batas kirim dan tidak dapat diubah.',
            session('errors')->getBag('default')->first()
        );
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_store_requires_title(): void
    {
        // Arrange
        $payload = ['title' => ''];

        // Act
        $response = $this->post_activity($payload);

        // Assert
        $response->assertSessionHasErrors('title');
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_store_requires_at_least_one_photo(): void
    {
        // Arrange
        $payload = ['photos' => []];

        // Act
        $response = $this->post_activity($payload);

        // Assert
        $response->assertSessionHasErrors('photos');
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_store_rejects_non_image_file(): void
    {
        // Arrange
        $payload = ['photos' => [UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')]];

        // Act
        $response = $this->post_activity($payload);

        // Assert
        $response->assertSessionHasErrors('photos.0');
        $this->assertDatabaseCount('activities', 0);
    }
}