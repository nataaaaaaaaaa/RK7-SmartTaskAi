<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\DailyReport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubmitReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $tz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tz = config('app.timezone');
        config(['report.cutoff_hour' => 10]);

        // Fake clock: 2026-11-18 12:00
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', $this->tz));

        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Insert a report with a plain 'Y-m-d' date, like a MySQL DATE column. */
    private function makeReport(string $date, bool $withActivity = true, ?string $submittedAt = null): int
    {
        $id = DB::table('daily_reports')->insertGetId([
            'user_id'      => $this->user->id,
            'report_date'  => $date,
            'submitted_at' => $submittedAt,
            'is_late'      => false,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        if ($withActivity) {
            Activity::create(['daily_report_id' => $id, 'title' => 'Rapat koordinasi']);
        }

        return $id;
    }

    private function submit(string $date)
    {
        return $this->actingAs($this->user)
            ->from('/kegiatan')
            ->post(route('reports.submit'), ['date' => $date]);
    }

    private function firstError(): string
    {
        return session('errors')->getBag('default')->first();
    }

    public function test_submit_is_rejected_when_no_report_exists_for_the_date(): void
    {
        // Arrange (no report is created)

        // Act
        $response = $this->submit('2026-11-18');

        // Assert
        $response->assertSessionHasErrors();
        $this->assertSame('Tambahkan minimal satu kegiatan sebelum mengirim laporan.', $this->firstError());
    }

    public function test_submit_is_rejected_when_report_has_no_activities(): void
    {
        // Arrange
        $this->makeReport('2026-11-18', withActivity: false);

        // Act
        $response = $this->submit('2026-11-18');

        // Assert
        $response->assertSessionHasErrors();
        $this->assertSame('Tambahkan minimal satu kegiatan sebelum mengirim laporan.', $this->firstError());
    }

    public function test_submit_is_rejected_when_report_was_already_submitted(): void
    {
        // Arrange
        $this->makeReport('2026-11-18', submittedAt: '2026-11-18 11:00:00');

        // Act
        $response = $this->submit('2026-11-18');

        // Assert
        $response->assertSessionHasErrors();
        $this->assertSame('Laporan ini sudah dikirim.', $this->firstError());
    }

    public function test_submit_on_time_marks_report_as_submitted_not_late(): void
    {
        // Arrange (deadline of 2026-11-18 is 2026-11-19 10:00, now is 12:00)
        $id = $this->makeReport('2026-11-18');

        // Act
        $response = $this->submit('2026-11-18');

        // Assert
        $response->assertSessionHas('success', 'Laporan harian berhasil dikirim.');
        $report = DailyReport::find($id);
        $this->assertNotNull($report->submitted_at);
        $this->assertFalse($report->is_late);
    }

    public function test_submit_after_deadline_marks_report_as_late(): void
    {
        // Arrange (deadline of 2026-11-16 was 2026-11-17 10:00)
        $id = $this->makeReport('2026-11-16');

        // Act
        $response = $this->submit('2026-11-16');

        // Assert
        $response->assertSessionHas('success', 'Laporan terkirim, tetapi ditandai terlambat karena melewati batas kirim.');
        $this->assertTrue(DailyReport::find($id)->is_late);
    }

    public function test_submit_exactly_at_deadline_is_still_on_time(): void
    {
        // Arrange (boundary: deadline of 2026-11-17 is 2026-11-18 10:00:00)
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', $this->tz));
        $id = $this->makeReport('2026-11-17');

        // Act
        $this->submit('2026-11-17');

        // Assert
        $this->assertFalse(DailyReport::find($id)->is_late);
    }

    public function test_submit_one_second_after_deadline_is_late(): void
    {
        // Arrange (boundary: one second past 2026-11-18 10:00:00)
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:01', $this->tz));
        $id = $this->makeReport('2026-11-17');

        // Act
        $this->submit('2026-11-17');

        // Assert
        $this->assertTrue(DailyReport::find($id)->is_late);
    }

    public function test_submit_requires_a_date(): void
    {
        // Arrange
        $payload = [];

        // Act
        $response = $this->actingAs($this->user)->from('/kegiatan')->post(route('reports.submit'), $payload);

        // Assert
        $response->assertSessionHasErrors('date');
    }
}