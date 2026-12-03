<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\AnnouncementRecipients;
use PHPUnit\Framework\TestCase;

class AnnouncementRecipientsTest extends TestCase
{
    private function candidate(string $email, int $number, bool $invited = true, bool $settled = false): array
    {
        return [
            'email' => $email,
            'chapterNumber' => $number,
            'linkKey' => 'key' . $number,
            'chapterId' => 100 + $number,
            'name' => 'Author ' . $number,
            'invited' => $invited,
            'settled' => $settled,
        ];
    }

    public function testAuthorOfTwoChaptersGetsOneMessageForTheLowestChapter(): void
    {
        $selected = AnnouncementRecipients::select([
            $this->candidate('A@x.org', 7),
            $this->candidate('a@x.org', 3),
        ]);

        $this->assertCount(1, $selected);
        $this->assertSame(3, $selected[0]['chapterNumber']);
        $this->assertSame('key3', $selected[0]['linkKey']);
    }

    public function testNotInvitedSettledAndEmailLessAuthorsAreSkipped(): void
    {
        $selected = AnnouncementRecipients::select([
            $this->candidate('b@x.org', 1, invited: false),
            $this->candidate('c@x.org', 4, settled: true),
            $this->candidate('', 5),
            $this->candidate('d@x.org', 6),
        ]);

        $this->assertSame([6], array_column($selected, 'chapterNumber'));
    }

    public function testSortedByChapterNumber(): void
    {
        $selected = AnnouncementRecipients::select([
            $this->candidate('e@x.org', 9),
            $this->candidate('f@x.org', 2),
        ]);

        $this->assertSame([2, 9], array_column($selected, 'chapterNumber'));
    }
}
