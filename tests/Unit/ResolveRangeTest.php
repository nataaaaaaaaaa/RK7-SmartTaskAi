<?php

namespace Tests\Unit;

use App\Http\Controllers\DailyReportController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class ResolveRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Fake clock: freeze "now" so currentDate() is always 2026-11-18
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00', 'Asia/Jakarta'));
        config(['report.cutoff_hour' => 10]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Stub: Request::validate() returns canned data and nothing is verified.
     */
    private function resolveWith(array $validated): array
    {
        $request = Mockery::mock(Request::class);
        $request->shouldReceive('validate')->andReturn($validated);

        $method = new ReflectionMethod(DailyReportController::class, 'resolveRange');
        $method->setAccessible(true);

        return $method->invoke(new DailyReportController(), $request);
    }

    public function test_defaults_to_last_seven_days_when_no_dates_given(): void
    {
        // Arrange
        $validated = [];

        // Act
        [$from, $to, $current] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-11-12', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
        $this->assertSame('2026-11-18', $current->toDateString());
    }

    public function test_uses_given_to_date_when_not_in_the_future(): void
    {
        // Arrange
        $validated = ['to' => '2026-11-15'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-11-09', $from->toDateString());
        $this->assertSame('2026-11-15', $to->toDateString());
    }

    public function test_clamps_future_to_date_to_current_date(): void
    {
        // Arrange
        $validated = ['to' => '2026-11-25'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-11-12', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
    }

    public function test_uses_given_from_date_when_it_is_before_to(): void
    {
        // Arrange
        $validated = ['from' => '2026-11-14'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-11-14', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
    }

    public function test_sets_from_equal_to_to_when_from_is_after_to(): void
    {
        // Arrange
        $validated = ['from' => '2026-11-20'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-11-18', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
    }

    public function test_limits_range_to_61_days_when_it_is_longer(): void
    {
        // Arrange
        $validated = ['from' => '2026-08-01'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-09-18', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
    }

    public function test_keeps_range_of_exactly_61_days_unchanged(): void
    {
        // Arrange (boundary: 61 days is allowed, only > 61 is trimmed)
        $validated = ['from' => '2026-09-18'];

        // Act
        [$from, $to] = $this->resolveWith($validated);

        // Assert
        $this->assertSame('2026-09-18', $from->toDateString());
        $this->assertSame('2026-11-18', $to->toDateString());
    }

    public function test_throws_validation_exception_when_date_is_invalid(): void
    {
        // Arrange
        // Mock: verifies validate() is called once with the expected rules
        $request = Mockery::mock(Request::class);
        $request->shouldReceive('validate')
            ->once()
            ->with(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']])
            ->andThrow(ValidationException::withMessages(['from' => 'The from field must be a valid date.']));

        $method = new ReflectionMethod(DailyReportController::class, 'resolveRange');
        $method->setAccessible(true);

        // Assert
        $this->expectException(ValidationException::class);

        // Act
        $method->invoke(new DailyReportController(), $request);
    }
}