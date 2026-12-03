<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\Correspondents;
use PHPUnit\Framework\TestCase;

class CorrespondentsTest extends TestCase
{
    private function p(string $email, string $name = ''): array
    {
        return ['email' => $email, 'name' => $name ?: strtoupper($email[0])];
    }

    /** @return array{cc: string[], replyTo: string[]} */
    private function emails(array $result): array
    {
        return [
            'cc' => array_column($result['cc'], 'email'),
            'replyTo' => array_column($result['replyTo'], 'email'),
        ];
    }

    public function testParseNotSet(): void
    {
        $this->assertNull(Correspondents::parse(null));
        $this->assertNull(Correspondents::parse(''));
    }

    public function testParseNone(): void
    {
        $this->assertSame([], Correspondents::parse('none'));
    }

    public function testParseIds(): void
    {
        $this->assertSame([3, 5], Correspondents::parse('3, 5,3,x,0'));
    }

    public function testCcExcludesSender(): void
    {
        $r = $this->emails(Correspondents::addresses(
            [$this->p('a@x.org'), $this->p('b@x.org'), $this->p('c@x.org')],
            $this->p('b@x.org'),
            ['author@x.org'],
            true
        ));
        $this->assertSame(['a@x.org', 'c@x.org'], $r['cc']);
        $this->assertSame(['a@x.org', 'b@x.org', 'c@x.org'], $r['replyTo']);
    }

    public function testSenderNotOnListIsInReplyTo(): void
    {
        $r = $this->emails(Correspondents::addresses(
            [$this->p('a@x.org'), $this->p('b@x.org')],
            $this->p('m@x.org'),
            ['author@x.org'],
            true
        ));
        $this->assertSame(['a@x.org', 'b@x.org'], $r['cc']);
        $this->assertSame(['a@x.org', 'b@x.org', 'm@x.org'], $r['replyTo']);
    }

    public function testToExcludedFromCc(): void
    {
        $r = $this->emails(Correspondents::addresses(
            [$this->p('a@x.org'), $this->p('b@x.org')],
            $this->p('a@x.org'),
            ['B@X.org'],
            true
        ));
        $this->assertSame([], $r['cc']);
        $this->assertSame(['a@x.org', 'b@x.org'], $r['replyTo']);
    }

    public function testDuplicatesAndCase(): void
    {
        $r = $this->emails(Correspondents::addresses(
            [$this->p('A@x.org'), $this->p('a@x.org'), $this->p('b@x.org')],
            $this->p('a@X.org'),
            ['author@x.org'],
            true
        ));
        $this->assertSame(['b@x.org'], $r['cc']);
        $this->assertSame(['A@x.org', 'b@x.org'], $r['replyTo']);
    }

    public function testNoCcMode(): void
    {
        $r = $this->emails(Correspondents::addresses(
            [$this->p('a@x.org'), $this->p('b@x.org')],
            $this->p('b@x.org'),
            ['author@x.org'],
            false
        ));
        $this->assertSame([], $r['cc']);
        $this->assertSame(['a@x.org', 'b@x.org'], $r['replyTo']);
    }

    public function testEmptyList(): void
    {
        $r = $this->emails(Correspondents::addresses([], $this->p('m@x.org'), ['author@x.org'], true));
        $this->assertSame([], $r['cc']);
        $this->assertSame([], $r['replyTo']);
    }

    public function testNoSender(): void
    {
        $r = $this->emails(Correspondents::addresses([$this->p('a@x.org')], null, ['author@x.org'], true));
        $this->assertSame(['a@x.org'], $r['cc']);
        $this->assertSame(['a@x.org'], $r['replyTo']);
    }

    public function testSenderQualifies(): void
    {
        $this->assertTrue(Correspondents::senderQualifies(4, [3, 4]));
        $this->assertFalse(Correspondents::senderQualifies(9, [3, 4]));
        $this->assertFalse(Correspondents::senderQualifies(null, [3]));
    }

    public function testSenderIsTheCandidateMatchingFrom(): void
    {
        $candidates = [
            ['id' => 7, 'email' => 'Ed@x.org', 'name' => 'Ed'],
            ['id' => 1, 'email' => 'm@x.org', 'name' => 'M'],
        ];
        $this->assertSame(7, Correspondents::senderByFrom(['ed@X.org'], $candidates)['id']);
        // The press address (a job, ORCID, a reminder) is nobody on the list.
        $this->assertNull(Correspondents::senderByFrom(['press@x.org'], $candidates));
        $this->assertNull(Correspondents::senderByFrom([], $candidates));
    }
}
