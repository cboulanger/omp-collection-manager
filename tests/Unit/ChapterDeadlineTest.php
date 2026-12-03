<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterDeadline;
use PHPUnit\Framework\TestCase;

class ChapterDeadlineTest extends TestCase
{
    public function testEffective(): void
    {
        $this->assertSame('2027-03-31', ChapterDeadline::effective(null, '2027-03-31'));
        $this->assertSame('2027-04-30', ChapterDeadline::effective('2027-04-30', '2027-03-31'));
        $this->assertNull(ChapterDeadline::effective('', null));
    }

    public function testIsOwn(): void
    {
        $this->assertFalse(ChapterDeadline::isOwn('2027-03-31', '2027-03-31'));
        $this->assertTrue(ChapterDeadline::isOwn('2027-04-30', '2027-03-31'));
        $this->assertFalse(ChapterDeadline::isOwn(null, '2027-03-31'));
    }
}
