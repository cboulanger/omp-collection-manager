<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\IcsCalendar;
use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use PHPUnit\Framework\TestCase;

class IcsCalendarTest extends TestCase
{
    private function render(): string
    {
        return IcsCalendar::render('Rivers, Rights and Rules', [
            new Milestone(7, 0, 'First drafts, due; now', '2027-01-16', null, true),
            new Milestone(8, 1, 'Planned publication', null, 'Autumn 2027', false),
        ], 'localhost', '20261203T120000Z');
    }

    public function testOnlyDatedMilestonesBecomeEvents(): void
    {
        $this->assertSame(1, substr_count($this->render(), 'BEGIN:VEVENT'));
    }

    public function testAllDayEvent(): void
    {
        $ics = $this->render();
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270116\r\n", $ics);
        $this->assertStringContainsString("DTEND;VALUE=DATE:20270117\r\n", $ics);
        $this->assertStringContainsString("UID:ocm-7@localhost\r\n", $ics);
        $this->assertStringContainsString("DTSTAMP:20261203T120000Z\r\n", $ics);
    }

    public function testSummaryIsEscaped(): void
    {
        $this->assertStringContainsString("SUMMARY:First drafts\\, due\\; now\r\n", $this->render());
    }

    public function testLongLinesAreFoldedAt75OctetsWithoutSplittingCharacters(): void
    {
        $label = str_repeat('Überarbeitete Fassung ', 10);
        $ics = IcsCalendar::render('x', [new Milestone(7, 0, $label, '2027-01-16', null, false)], 'localhost', '20261203T120000Z');
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'), 'a fold split a character');
        }
        $unfolded = str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('SUMMARY:' . $label . "\r\n", $unfolded);
    }

    public function testOwnDeadlineWithoutIdGetsAStableUid(): void
    {
        $ics = IcsCalendar::render('x', [new Milestone(null, 2, 'Your deadline', '2027-01-16', null, true, true)], 'localhost', '20261203T120000Z');
        $this->assertStringContainsString("UID:ocm-own-deadline@localhost\r\n", $ics);
    }

    public function testEveryLineEndsWithCrlf(): void
    {
        $ics = $this->render();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertSame(0, preg_match("/(?<!\r)\n/", $ics));
    }
}
