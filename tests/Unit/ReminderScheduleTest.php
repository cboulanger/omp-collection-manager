<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ReminderSchedule;
use PHPUnit\Framework\TestCase;

class ReminderScheduleTest extends TestCase
{
    private const TODAY = '2027-03-01';

    private function state(array $values = []): ChapterState
    {
        $state = new ChapterState();
        $state->chapterId = 1;
        foreach ($values as $key => $value) {
            $state->$key = $value;
        }

        return $state;
    }

    public function testNothingWhenPausedDeliveredOrWithoutDeadline(): void
    {
        $this->assertNull(ReminderSchedule::due($this->state(['remindersPaused' => true]), '2027-03-10', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(['contribution' => ChapterState::DELIVERED]), '2027-03-10', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(['contribution' => ChapterState::DECLINED]), '2027-02-10', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(), null, self::TODAY));
    }

    public function testReminderInsideTheWindow(): void
    {
        $this->assertSame(ReminderSchedule::REMINDER, ReminderSchedule::due($this->state(), '2027-03-15', self::TODAY));
        $this->assertSame(ReminderSchedule::REMINDER, ReminderSchedule::due($this->state(['contribution' => ChapterState::WRITING]), '2027-03-01', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(), '2027-03-16', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(['reminderSent' => '2027-02-28 03:00:00']), '2027-03-10', self::TODAY));
    }

    public function testOverdue(): void
    {
        $this->assertSame(ReminderSchedule::OVERDUE, ReminderSchedule::due($this->state(), '2027-02-28', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(['overdueCount' => 1, 'lastOverdue' => '2027-02-16 03:00:00']), '2027-02-01', self::TODAY));
        $this->assertSame(ReminderSchedule::OVERDUE, ReminderSchedule::due($this->state(['overdueCount' => 1, 'lastOverdue' => '2027-02-15 23:00:00']), '2027-02-01', self::TODAY));
        $this->assertNull(ReminderSchedule::due($this->state(['overdueCount' => 3, 'lastOverdue' => '2027-01-01 03:00:00']), '2026-12-01', self::TODAY));
    }

    public function testNext(): void
    {
        $this->assertSame(['kind' => ReminderSchedule::REMINDER, 'date' => '2027-03-16'], ReminderSchedule::next($this->state(), '2027-03-30', self::TODAY));
        $this->assertSame(['kind' => ReminderSchedule::REMINDER, 'date' => self::TODAY], ReminderSchedule::next($this->state(), '2027-03-10', self::TODAY));
        $this->assertSame(['kind' => ReminderSchedule::OVERDUE, 'date' => '2027-03-11'], ReminderSchedule::next($this->state(['reminderSent' => '2027-02-24 03:00:00']), '2027-03-10', self::TODAY));
        $this->assertSame(['kind' => ReminderSchedule::OVERDUE, 'date' => '2027-03-09'], ReminderSchedule::next($this->state(['overdueCount' => 1, 'lastOverdue' => '2027-02-23 03:00:00']), '2027-02-22', self::TODAY));
        $this->assertSame(['kind' => ReminderSchedule::OVERDUE, 'date' => self::TODAY], ReminderSchedule::next($this->state(['overdueCount' => 2, 'lastOverdue' => '2027-01-01 03:00:00']), '2026-12-01', self::TODAY));
        $this->assertNull(ReminderSchedule::next($this->state(['overdueCount' => 3]), '2026-12-01', self::TODAY));
        $this->assertNull(ReminderSchedule::next($this->state(['remindersPaused' => true]), '2027-03-30', self::TODAY));
        $this->assertNull(ReminderSchedule::next($this->state(), null, self::TODAY));
    }

    public function testInvitedLongEnough(): void
    {
        $this->assertTrue(ReminderSchedule::invitedLongEnough('2027-02-22 10:00:00', self::TODAY));
        $this->assertFalse(ReminderSchedule::invitedLongEnough('2027-02-23 10:00:00', self::TODAY));
    }

    public function testResetReminders(): void
    {
        $state = $this->state(['reminderSent' => '2027-02-01 03:00:00', 'overdueCount' => 2, 'lastOverdue' => '2027-02-20 03:00:00']);
        $state->resetReminders();
        $this->assertNull($state->reminderSent);
        $this->assertSame(0, $state->overdueCount);
        $this->assertNull($state->lastOverdue);
    }

    public function testFirstEligibleDay(): void
    {
        $this->assertNull(ReminderSchedule::firstEligibleDay([]));
        $this->assertSame('2027-03-08', ReminderSchedule::firstEligibleDay(['2027-03-05 09:00:00', '2027-03-01 18:00:00']));
    }
}
