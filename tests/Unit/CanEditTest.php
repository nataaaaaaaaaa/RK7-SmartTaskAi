<?php

namespace Tests\Unit;

use App\Http\Controllers\DailyReportController;
use App\Models\DailyReport;
use Carbon\Carbon;
use ReflectionMethod;
use Tests\TestCase;

class CanEditTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Stub: a hand-written DailyReport whose isOverdue() returns a fixed value,
     * so canEdit() is tested without depending on the system clock.
     */
    private function makeReport(bool $submitted, bool $overdue): DailyReport
    {
        $report = new class extends DailyReport {
            public bool $overdueStub = false;

            public function isOverdue(): bool
            {
                return $this->overdueStub;
            }
        };

        $report->overdueStub = $overdue;
        $report->submitted_at = $submitted ? Carbon::now() : null;

        return $report;
    }

    private function canEdit(DailyReport $report): bool
    {
        $method = new ReflectionMethod(DailyReportController::class, 'canEdit');
        $method->setAccessible(true);

        return $method->invoke(new DailyReportController(), $report);
    }

    public function test_cannot_edit_when_report_is_submitted_and_overdue(): void
    {
        // Arrange
        $report = $this->makeReport(submitted: true, overdue: true);

        // Act
        $result = $this->canEdit($report);

        // Assert
        $this->assertFalse($result);
    }

    public function test_can_edit_when_report_is_not_submitted_even_if_overdue(): void
    {
        // Arrange
        $report = $this->makeReport(submitted: false, overdue: true);

        // Act
        $result = $this->canEdit($report);

        // Assert
        $this->assertTrue($result);
    }

    public function test_can_edit_when_report_is_submitted_but_not_overdue(): void
    {
        // Arrange
        $report = $this->makeReport(submitted: true, overdue: false);

        // Act
        $result = $this->canEdit($report);

        // Assert
        $this->assertTrue($result);
    }
}