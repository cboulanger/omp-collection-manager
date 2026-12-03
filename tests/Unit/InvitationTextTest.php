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

    public function testToHtml(): void
    {
        $this->assertSame(
            '<p>Dear Ann,</p><p>A<br>B <a href="https://e.org/x">https://e.org/x</a></p>',
            InvitationText::toHtml("Dear Ann,\n\nA\nB https://e.org/x")
        );
    }

    public function testToHtmlEscapes(): void
    {
        $this->assertSame('<p>&lt;script&gt;&amp;</p>', InvitationText::toHtml('<script>&'));
    }

    public function testToHtmlLeavesTrailingPunctuationOutOfLinks(): void
    {
        $this->assertSame(
            '<p>See <a href="https://e.org/a">https://e.org/a</a>. Or (<a href="https://e.org/b">https://e.org/b</a>), <a href="https://e.org/c?x=1">https://e.org/c?x=1</a>!</p>',
            InvitationText::toHtml('See https://e.org/a. Or (https://e.org/b), https://e.org/c?x=1!')
        );
    }

    public function testToHtmlHandlesWindowsNewlines(): void
    {
        $this->assertSame('<p>A</p><p>B</p>', InvitationText::toHtml("A\r\n\r\nB"));
    }
}
