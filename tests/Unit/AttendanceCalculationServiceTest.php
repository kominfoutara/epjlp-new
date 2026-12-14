<?php

namespace Tests\Unit;

use App\Services\Attendance\AttendanceCalculationService;
use PHPUnit\Framework\TestCase;

class AttendanceCalculationServiceTest extends TestCase
{
    private AttendanceCalculationService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new AttendanceCalculationService();
    }

    public function test_calculate_late_returns_positive_duration_when_after_schedule(): void
    {
        $this->assertSame('00:21:18', $this->calculator->calculateLate('07:51:18', '07:30:00'));
        $this->assertSame('00:18:30', $this->calculator->calculateLate('07:48:30', '07:30:00'));
        $this->assertSame('00:18:26', $this->calculator->calculateLate('07:48:26', '07:30:00'));
        $this->assertSame('01:05:39', $this->calculator->calculateLate('08:35:39', '07:30:00'));
    }

    public function test_calculate_late_returns_zero_when_on_time_or_early(): void
    {
        $this->assertSame('00:00:00', $this->calculator->calculateLate('07:30:00', '07:30:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateLate('06:57:15', '07:30:00'));
    }

    public function test_calculate_early_leave_returns_positive_duration_when_before_schedule(): void
    {
        $this->assertSame('00:02:09', $this->calculator->calculateEarlyLeave('15:57:51', '16:00:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateEarlyLeave('16:00:00', '16:00:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateEarlyLeave('16:05:00', '16:00:00'));
    }

    public function test_calculate_compensation_returns_positive_overtime_duration_when_after_schedule(): void
    {
        $this->assertSame('02:22:09', $this->calculator->calculateCompensation('18:22:09', '16:00:00'));
        $this->assertSame('00:05:00', $this->calculator->calculateCompensation('16:05:00', '16:00:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateCompensation('16:00:00', '16:00:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateCompensation('15:57:51', '16:00:00'));
    }
}
