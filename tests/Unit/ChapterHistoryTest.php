<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterHistory;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use PHPUnit\Framework\TestCase;

class ChapterHistoryTest extends TestCase
{
    private function log(string $event, ?string $date, bool $suppressed = false): object
    {
        return (object) ['event' => $event, 'recipient' => 'ann@example.org', 'sent_by' => 7, 'date_sent' => $date, 'suppressed' => $suppressed ? 1 : 0];
    }

    public function testMergesAndSortsNewestFirst(): void
    {
        $user = new ChapterUser();
        $user->dateInvited = '2026-12-02 09:00:00';
        $user->dateFirstOpened = '2026-12-10 08:00:00';
        $history = ChapterHistory::build(
            [$this->log('chapter_invitation', '2026-12-04 10:00:00'), $this->log('chapter_reminder', '2027-03-17 06:00:00')],
            [$user],
            null,
            null
        );
        $this->assertSame(['reminder', 'opened', 'invitation', 'linkCreated'], array_column($history, 'event'));
        $this->assertSame('ann@example.org', $history[2]['who']);
        $this->assertSame(7, $history[2]['sentBy']);
        $this->assertSame('', $history[1]['who']);
    }

    public function testSuppressedEntry(): void
    {
        $user = new ChapterUser();
        $user->dateInvited = '2026-12-02 09:00:00';
        $history = ChapterHistory::build([$this->log('chapter_invitation', null, true)], [$user], null, null);
        $this->assertSame(['linkCreated', 'invitation'], array_column($history, 'event'));
        $this->assertTrue($history[1]['suppressed']);
        $this->assertNull($history[1]['date']);
    }

    public function testAnnouncementIsNamed(): void
    {
        $history = ChapterHistory::build([$this->log('volume_announcement', '2026-12-06 10:00:00')], [], null, null);
        $this->assertSame('announcement', $history[0]['event']);
    }

    public function testStateDates(): void
    {
        $history = ChapterHistory::build([], [], '2026-12-05 10:00:00', null);
        $this->assertSame(['declinedState'], array_column($history, 'event'));
    }
}
