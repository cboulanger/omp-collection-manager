<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;
use PHPUnit\Framework\TestCase;

class TimelineTest extends TestCase
{
    private const TODAY = '2027-01-01';

    private function milestone(int $seq, ?string $date, ?string $text = null, bool $deadline = false, string $label = 'x'): Milestone
    {
        return new Milestone(null, $seq, $label, $date, $text, $deadline);
    }

    private function states(array $milestones): array
    {
        return array_map(fn ($entry) => $entry['state'], Timeline::states($milestones, self::TODAY));
    }

    public function testPastIsDoneFirstUpcomingIsNowRestAndUndatedAreNone(): void
    {
        $milestones = [
            $this->milestone(0, '2026-10-01'),
            $this->milestone(1, '2027-01-16'),
            $this->milestone(2, '2027-03-15'),
            $this->milestone(3, null, 'Autumn 2027'),
        ];

        $this->assertSame(['done', 'now', 'none', 'none'], $this->states($milestones));
        $this->assertSame('2027-01-16', Timeline::next($milestones, self::TODAY)->date);
    }

    public function testAllPastMeansNoNextMilestone(): void
    {
        $milestones = [$this->milestone(0, '2026-10-01'), $this->milestone(1, '2026-12-01')];

        $this->assertSame(['done', 'done'], $this->states($milestones));
        $this->assertNull(Timeline::next($milestones, self::TODAY));
    }

    public function testMilestoneDatedTodayIsNow(): void
    {
        $this->assertSame(['now'], $this->states([$this->milestone(0, self::TODAY)]));
    }

    public function testStatesFollowSeqOrder(): void
    {
        $states = Timeline::states([$this->milestone(1, '2027-03-15', null, false, 'b'), $this->milestone(0, '2027-01-16', null, false, 'a')], self::TODAY);

        $this->assertSame(['a', 'b'], array_map(fn ($e) => $e['milestone']->label, $states));
    }

    public function testValidTimelineWithoutChapterDeadline(): void
    {
        $this->assertNull(Timeline::validate([$this->milestone(0, '2027-01-16'), $this->milestone(1, null, 'Autumn 2027')]));
    }

    public function testChapterDeadlineNeedsARealDate(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.deadlineDate',
            Timeline::validate([$this->milestone(0, null, 'Autumn 2027', true)])
        );
    }

    public function testOnlyOneChapterDeadline(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.twoDeadlines',
            Timeline::validate([$this->milestone(0, '2027-01-16', null, true), $this->milestone(1, '2027-02-16', null, true)])
        );
    }

    public function testImpossibleDateIsRejected(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.date',
            Timeline::validate([$this->milestone(0, '2027-02-30')])
        );
    }

    public function testEmptyLabelIsRejected(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.label',
            Timeline::validate([$this->milestone(0, '2027-01-16', null, false, '  ')])
        );
    }

    public function testOverlongLabelIsRejected(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.labelLength',
            Timeline::validate([$this->milestone(0, '2027-01-16', null, false, str_repeat('ä', 256))])
        );
        $this->assertNull(Timeline::validate([$this->milestone(0, '2027-01-16', null, false, str_repeat('ä', 255))]));
    }

    public function testOverlongDateTextIsRejected(): void
    {
        $this->assertSame(
            'plugins.generic.ompCollectionManager.settings.timeline.error.dateLength',
            Timeline::validate([$this->milestone(0, null, str_repeat('ü', 65))])
        );
        $this->assertNull(Timeline::validate([$this->milestone(0, null, str_repeat('ü', 64))]));
    }

    public function testParseDateInput(): void
    {
        $this->assertSame(['2027-01-16', null], Timeline::parseDateInput('2027-01-16'));
        $this->assertSame([null, 'Autumn 2027'], Timeline::parseDateInput(' Autumn 2027 '));
        $this->assertSame([null, null], Timeline::parseDateInput(''));
    }
}
