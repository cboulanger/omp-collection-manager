<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;
use PHPUnit\Framework\TestCase;

class PersonalTimelineTest extends TestCase
{
    /** @return Milestone[] */
    private function volume(bool $withDeadline = true): array
    {
        return [
            new Milestone(1, 0, 'Abstracts', '2027-01-10', null, false),
            new Milestone(2, 1, 'First drafts', '2027-03-01', null, $withDeadline),
            new Milestone(3, 2, 'Workshop', '2027-05-01', null, false),
            new Milestone(4, 3, 'Publication', null, 'Autumn 2027', false),
        ];
    }

    public function testNoOwnDeadlineLeavesTheTimelineAlone(): void
    {
        $this->assertEquals($this->volume(), Timeline::personal($this->volume(), null, 'Your deadline'));
    }

    public function testOwnDeadlineEqualToTheVolumeDeadlineChangesNothing(): void
    {
        $this->assertEquals($this->volume(), Timeline::personal($this->volume(), '2027-03-01', 'Your deadline'));
    }

    public function testOwnDeadlineReplacesTheDateOfTheChapterDeadline(): void
    {
        $personal = Timeline::personal($this->volume(), '2027-04-15', 'Your deadline');
        $this->assertCount(4, $personal);
        $deadline = $personal[1];
        $this->assertSame(2, $deadline->id);
        $this->assertSame('First drafts', $deadline->label);
        $this->assertSame('2027-04-15', $deadline->date);
        $this->assertTrue($deadline->isOwnDeadline);
        $this->assertSame('2027-03-01', $deadline->volumeDate);
    }

    public function testTheVolumeMilestonesAreNotModified(): void
    {
        $volume = $this->volume();
        Timeline::personal($volume, '2027-04-15', 'Your deadline');
        $this->assertSame('2027-03-01', $volume[1]->date);
        $this->assertFalse($volume[1]->isOwnDeadline);
    }

    public function testNextMilestoneIsTheOwnDeadline(): void
    {
        $personal = Timeline::personal($this->volume(), '2027-04-15', 'Your deadline');
        $this->assertSame('2027-04-15', Timeline::next($personal, '2027-03-05')?->date);
    }

    public function testWithoutAChapterDeadlineTheOwnDeadlineIsInsertedInDateOrder(): void
    {
        $personal = Timeline::personal($this->volume(false), '2027-04-15', 'Your deadline');
        $this->assertSame(['Abstracts', 'First drafts', 'Your deadline', 'Workshop', 'Publication'], array_map(fn ($m) => $m->label, $personal));
        $this->assertSame([0, 1, 2, 3, 4], array_map(fn ($m) => $m->seq, $personal));
        $this->assertNull($personal[2]->id);
        $this->assertTrue($personal[2]->isOwnDeadline);
        $this->assertNull($personal[2]->volumeDate);
    }

    public function testInsertedOwnDeadlineAfterAllDatedMilestonesGoesBeforeUndatedOnes(): void
    {
        $personal = Timeline::personal($this->volume(false), '2027-06-01', 'Your deadline');
        $this->assertSame(['Abstracts', 'First drafts', 'Workshop', 'Your deadline', 'Publication'], array_map(fn ($m) => $m->label, $personal));
    }

    public function testDaysUntilCountsCalendarDaysAcrossTheClockChange(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            $this->assertSame(2, Timeline::daysUntil('2027-03-29', '2027-03-27'));
            $this->assertSame(-2, Timeline::daysUntil('2027-03-27', '2027-03-29'));
            $this->assertSame(0, Timeline::daysUntil('2027-03-28', '2027-03-28'));
        } finally {
            date_default_timezone_set($zone);
        }
    }
}
