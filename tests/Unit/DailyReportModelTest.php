<?php

namespace Tests\Unit;

use App\Models\DailyReport;
use Carbon\Carbon;
use Tests\TestCase;

class DailyReportModelTest extends TestCase
{
    private string $tz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tz = config('app.timezone');
        config(['report.cutoff_hour' => 10]);

        // Fake clock: freeze "now" at 2026-11-18 12:00
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', $this->tz));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- currentDate() ----------

    public function test_current_date_uses_now_when_no_time_is_given(): void
    {
        // Arrange (clock frozen at 2026-11-18 12:00)

        // Act
        $date = DailyReport::currentDate();

        // Assert
        $this->assertSame('2026-11-18', $date->toDateString());
    }

    public function test_current_date_is_previous_day_before_cutoff_hour(): void
    {
        // Arrange
        $at = Carbon::parse('2026-11-18 09:59:00', $this->tz);

        // Act
        $date = DailyReport::currentDate($at);

        // Assert
        $this->assertSame('2026-11-17', $date->toDateString());
    }

    public function test_current_date_is_same_day_exactly_at_cutoff_hour(): void
    {
        // Arrange
        $at = Carbon::parse('2026-11-18 10:00:00', $this->tz);

        // Act
        $date = DailyReport::currentDate($at);

        // Assert
        $this->assertSame('2026-11-18', $date->toDateString());
    }

    // ---------- deadline() ----------

    public function test_deadline_is_next_day_at_cutoff_hour(): void
    {
        // Arrange
        $report = new DailyReport(['report_date' => '2026-11-17']);

        // Act
        $deadline = $report->deadline();

        // Assert
        $this->assertSame('2026-11-18 10:00:00', $deadline->format('Y-m-d H:i:s'));
    }

    // ---------- isOverdue() ----------

    public function test_is_overdue_when_now_is_after_deadline(): void
    {
        // Arrange (deadline 2026-11-18 10:00, now 12:00)
        $report = new DailyReport(['report_date' => '2026-11-17']);

        // Act
        $overdue = $report->isOverdue();

        // Assert
        $this->assertTrue($overdue);
    }

    public function test_is_not_overdue_when_now_is_before_deadline(): void
    {
        // Arrange (deadline 2026-11-19 10:00, now 2026-11-18 12:00)
        $report = new DailyReport(['report_date' => '2026-11-18']);

        // Act
        $overdue = $report->isOverdue();

        // Assert
        $this->assertFalse($overdue);
    }

    public function test_is_not_overdue_exactly_at_deadline(): void
    {
        // Arrange (boundary: only strictly after the deadline counts as overdue)
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', $this->tz));
        $report = new DailyReport(['report_date' => '2026-11-17']);

        // Act
        $overdue = $report->isOverdue();

        // Assert
        $this->assertFalse($overdue);
    }

    // ---------- status attribute ----------

    public function test_status_is_draft_when_report_is_not_submitted(): void
    {
        // Arrange
        $report = new DailyReport(['submitted_at' => null, 'is_late' => false]);

        // Act
        $status = $report->status;

        // Assert
        $this->assertSame('draft', $status);
    }

    public function test_status_is_submitted_when_sent_on_time(): void
    {
        // Arrange
        $report = new DailyReport(['submitted_at' => Carbon::now(), 'is_late' => false]);

        // Act
        $status = $report->status;

        // Assert
        $this->assertSame('submitted', $status);
    }

    public function test_status_is_late_when_sent_after_deadline(): void
    {
        // Arrange
        $report = new DailyReport(['submitted_at' => Carbon::now(), 'is_late' => true]);

        // Act
        $status = $report->status;

        // Assert
        $this->assertSame('late', $status);
    }
}