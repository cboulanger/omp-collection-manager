<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\InvitationText;
use PHPUnit\Framework\TestCase;

class InvitationTextTest extends TestCase
{
    public function testFillReplacesKnownAndKeepsUnknown(): void
    {
        $this->assertSame('Dear Ann, {$x}', InvitationText::fill('Dear {$authorName}, {$x}', ['authorName' => 'Ann']));
    }

    public function testToPlainText(): void
    {
        $html = '<p>Dear Ann,</p><p>Line1<br>Line2 <a href="https://e.org/a">https://e.org/a</a> &amp; co</p>';
        $this->assertSame("Dear Ann,\n\nLine1\nLine2 https://e.org/a & co", InvitationText::toPlainText($html));
    }

    public function testToPlainTextKeepsPlainNewlines(): void
    {
        $this->assertSame("Dear Ann,\n\nBody", InvitationText::toPlainText("Dear Ann,\n\n\n\nBody\n"));
    }

    public function testInsertNoteAfterSalutation(): void
    {
        $this->assertSame("Dear Ann,\n\nSorry.\n\nBody", InvitationText::insertNote("Dear Ann,\n\nBody", ' Sorry. '));
    }

    public function testInsertEmptyNote(): void
    {
        $this->assertSame("Dear Ann,\n\nBody", InvitationText::insertNote("Dear Ann,\n\nBody", "  \n"));
    }

    public function testInsertNoteWithoutParagraphs(): void
    {
        $this->assertSame("Hi\n\nN", InvitationText::insertNote('Hi', 'N'));
    }

    public function testInsertNoteHtml(): void
    {
        $this->assertSame(
            '<p>Dear A,</p><p>Sorry &lt;b&gt;<br>really</p><p>Body</p>',
            InvitationText::insertNoteHtml('<p>Dear A,</p><p>Body</p>', " Sorry <b>\nreally ")
        );
    }

    public function testInsertNoteHtmlEmpty(): void
    {
        $this->assertSame('<p>Dear A,</p>', InvitationText::insertNoteHtml('<p>Dear A,</p>', '  '));
    }

    public function testInsertNoteHtmlWithoutParagraph(): void
    {
        $this->assertSame('Hi<p>N</p>', InvitationText::insertNoteHtml('Hi', 'N'));
    }

    public function testHasLinkFindsHref(): void
    {
        $this->assertTrue(InvitationText::hasLink('<p><a href="https://x/chapter/abc123">Open</a></p>', 'abc123'));
    }

    public function testHasLinkIgnoresText(): void
    {
        $this->assertFalse(InvitationText::hasLink('<p>https://x/chapter/abc123</p>', 'abc123'));
    }

    public function testHasLinkDecodesEntities(): void
    {
        $this->assertTrue(InvitationText::hasLink('<a href="https://x/?a=1&amp;k=abc123">x</a>', 'a=1&k=abc123'));
    }
}
