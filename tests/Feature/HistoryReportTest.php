<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HistoryReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config(['report.cutoff_hour' => 10, 'report.work_days' => [1, 2, 3, 4, 5]]);

        // Fake clock: Wednesday 2026-11-18 12:00
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', config('app.timezone')));

        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Insert a report with a plain 'Y-m-d' date, like a MySQL DATE column. */
    private function makeReport(string $date, ?string $submittedAt = null, bool $late = false, int $activities = 0, int $photosPerActivity = 0): int
    {
        $id = DB::table('daily_reports')->insertGetId([
            'user_id'      => $this->user->id,
            'report_date'  => $date,
            'submitted_at' => $submittedAt,
            'is_late'      => $late,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        for ($i = 0; $i < $activities; $i++) {
            $activity = Activity::create(['daily_report_id' => $id, 'title' => "Kegiatan {$i}"]);
            for ($p = 0; $p < $photosPerActivity; $p++) {
                $activity->photos()->create(['path' => "activity-photos/{$id}-{$i}-{$p}.jpg"]);
            }
        }

        return $id;
    }

    private function history(string $from, string $to)
    {
        return $this->actingAs($this->user)->get(route('report', ['from' => $from, 'to' => $to]));
    }

    private function statusOn(string $date): string
    {
        return $this->history($date, $date)->viewData('days')->first()['status'];
    }

    public function test_day_is_submitted_when_report_was_sent_on_time(): void
    {
        // Arrange
        $this->makeReport('2026-11-17', submittedAt: '2026-11-17 15:00:00', activities: 1);

        // Act
        $status = $this->statusOn('2026-11-17');

        // Assert
        $this->assertSame('submitted', $status);
    }

    public function test_day_is_late_when_report_was_sent_after_deadline(): void
    {
        // Arrange
        $this->makeReport('2026-11-17', submittedAt: '2026-11-18 11:00:00', late: true, activities: 1);

        // Act
        $status = $this->statusOn('2026-11-17');

        // Assert
        $this->assertSame('late', $status);
    }

    public function test_day_is_draft_when_report_has_activities_but_is_not_sent(): void
    {
        // Arrange
        $this->makeReport('2026-11-17', activities: 1);

        // Act
        $status = $this->statusOn('2026-11-17');

        // Assert
        $this->assertSame('draft', $status);
    }

    public function test_workday_with_empty_report_is_missing(): void
    {
        // Arrange (report row exists but has no activities)
        $this->makeReport('2026-11-17');

        // Act
        $status = $this->statusOn('2026-11-17');

        // Assert
        $this->assertSame('missing', $status);
    }

    public function test_workday_without_report_is_missing(): void
    {
        // Arrange (no report; 2026-11-17 is a Tuesday)

        // Act
        $status = $this->statusOn('2026-11-17');

        // Assert
        $this->assertSame('missing', $status);
    }

    public function test_weekend_without_report_is_off(): void
    {
        // Arrange (no report; 2026-11-14 is a Saturday)

        // Act
        $status = $this->statusOn('2026-11-14');

        // Assert
        $this->assertSame('off', $status);
    }

    public function test_days_are_listed_from_newest_to_oldest(): void
    {
        // Arrange
        $from = '2026-11-16';
        $to   = '2026-11-18';

        // Act
        $days = $this->history($from, $to)->viewData('days');

        // Assert
        $dates = $days->map(fn ($d) => $d['date']->toDateString())->all();
        $this->assertSame(['2026-11-18', '2026-11-17', '2026-11-16'], $dates);
    }

    public function test_stats_count_statuses_activities_photos_and_compliance(): void
    {
        // Arrange
        // Wed 11-18: submitted on time, 2 activities x 1 photo
        // Tue 11-17: late, 1 activity without photo
        // Mon 11-16: no report (missing)
        $this->makeReport('2026-11-18', submittedAt: '2026-11-18 11:30:00', activities: 2, photosPerActivity: 1);
        $this->makeReport('2026-11-17', submittedAt: '2026-11-18 11:00:00', late: true, activities: 1);

        // Act
        $stats = $this->history('2026-11-16', '2026-11-18')->viewData('stats');

        // Assert
        $this->assertSame(1, $stats['submitted']);
        $this->assertSame(1, $stats['late']);
        $this->assertSame(0, $stats['draft']);
        $this->assertSame(1, $stats['missing']);
        $this->assertSame(3, $stats['workdays']);
        $this->assertEquals(67, $stats['compliance']);
        $this->assertSame(3, $stats['activities']);
        $this->assertSame(2, $stats['photos']);
    }

    public function test_compliance_is_zero_when_range_has_no_workdays(): void
    {
        // Arrange (Saturday and Sunday only)
        $from = '2026-11-14';
        $to   = '2026-11-15';

        // Act
        $stats = $this->history($from, $to)->viewData('stats');

        // Assert
        $this->assertSame(0, $stats['workdays']);
        $this->assertSame(0, $stats['compliance']);
    }
}