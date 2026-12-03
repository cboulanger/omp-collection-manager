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

    public function testLinkifyBareUrl(): void
    {
        $this->assertSame(
            '<p>here: <a href="https://x.org/c/abc">https://x.org/c/abc</a>.</p>',
            InvitationText::linkify('<p>here: https://x.org/c/abc.</p>')
        );
    }

    public function testLinkifyLeavesExistingLinks(): void
    {
        $html = '<p><a href="https://x.org/a">https://x.org/a</a> and <a href="https://x.org/b">page</a></p>';
        $this->assertSame($html, InvitationText::linkify($html));
    }

    public function testBlocksToParagraphsDivs(): void
    {
        $this->assertSame(
            'line one<p>line two</p><p>three</p>',
            InvitationText::blocksToParagraphs('line one<div>line two</div><div dir="ltr">three</div>')
        );
    }

    public function testBlocksToParagraphsHeadingsAndQuotes(): void
    {
        $this->assertSame(
            '<p>Title</p><p>quoted</p>',
            InvitationText::blocksToParagraphs('<h2 class="x">Title</h2><blockquote type="cite">quoted</blockquote>')
        );
    }

    public function testBlocksToParagraphsSeparatesTableCells(): void
    {
        $out = InvitationText::blocksToParagraphs('<table><tr><td>a</td><td>b</td></tr></table>');
        $this->assertStringContainsString('a </td>', $out);
        $this->assertStringContainsString('<p><td>', $out);
    }
}
