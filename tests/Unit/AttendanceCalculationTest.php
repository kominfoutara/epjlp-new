<?php

namespace Tests\Unit;

use App\Services\Attendance\AttendanceCalculationService;
use PHPUnit\Framework\TestCase;

class AttendanceCalculationTest extends TestCase
{
    private AttendanceCalculationService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new AttendanceCalculationService();
    }

    public function test_late_duration_is_calculated_in_the_correct_direction(): void
    {
        $this->assertSame('00:25:51', $this->calculator->calculateLate('07:55:51', '07:30:00'));
        $this->assertSame('00:00:00', $this->calculator->calculateLate('07:29:59', '07:30:00'));
    }

    public function test_early_leave_and_compensation_durations_are_positive(): void
    {
        $this->assertSame('00:25:00', $this->calculator->calculateEarlyLeave('15:35:00', '16:00:00'));
        $this->assertSame('00:30:00', $this->calculator->calculateCompensation('16:30:00', '16:00:00'));
    }
}
