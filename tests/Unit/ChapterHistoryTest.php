<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterHistory;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use PHPUnit\Framework\TestCase;

class ChapterHistoryTest extends TestCase
{
    private function log(string $event, ?string $date, bool $suppressed = false, ?int $logId = null): object
    {
        return (object) ['log_id' => $logId, 'event' => $event, 'recipient' => 'ann@example.org', 'sent_by' => 7, 'date_sent' => $date, 'suppressed' => $suppressed ? 1 : 0];
    }

    private function record(?int $logId, string $source, string $title, string $date, string $body = '', ?string $delivery = null): object
    {
        return (object) ['record_id' => 1, 'chapter_user_id' => 3, 'source' => $source, 'title' => $title, 'date_event' => $date, 'body' => $body, 'created_by' => 7, 'log_id' => $logId, 'delivery' => $delivery];
    }

    public function testRecordReplacesItsLogRow(): void
    {
        $history = ChapterHistory::build(
            [$this->log('chapter_invitation', '2026-12-04 10:00:00', false, 5), $this->log('chapter_reminder', '2027-03-17 06:00:00', false, 6)],
            [],
            null,
            null,
            [
                $this->record(5, 'invitation', 'Invitation sent: "X"', '2026-12-04 10:00:01', '<p>Dear</p>', 'sent'),
                $this->record(null, 'manual', 'Email by author Feb 2nd', '2027-02-02 09:00:00', '<p>Hi</p>'),
            ]
        );
        $this->assertSame(['reminder', 'record', 'record'], array_column($history, 'event'));
        $this->assertSame([null, 'Email by author Feb 2nd', 'Invitation sent: "X"'], array_column($history, 'title'));
        $this->assertSame('<p>Hi</p>', $history[1]['body']);
        $this->assertSame(3, $history[1]['chapterUserId']);
    }

    public function testSuppressedRecord(): void
    {
        $history = ChapterHistory::build([], [], null, null, [$this->record(9, 'message', 'Message sent: "Y"', '2026-12-05 10:00:00', '<p>x</p>', 'suppressed')]);
        $this->assertTrue($history[0]['suppressed']);
        $this->assertSame('message', $history[0]['source']);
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

    public function testOverdueReminder(): void
    {
        $row = $this->log('chapter_overdue', '2027-04-01 06:00:00');
        $row->sent_by = null;
        $history = ChapterHistory::build([$row], [], null, null);
        $this->assertSame('overdue', $history[0]['event']);
        $this->assertNull($history[0]['sentBy']);
    }
}
