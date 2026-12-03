<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\MailText;
use PHPUnit\Framework\TestCase;

class MailTextTest extends TestCase
{
    public function testTitleMarkupIsRemoved(): void
    {
        $this->assertSame('Rivers, Rights and Rules', MailText::plain('<i>Rivers</i>, Rights and <b>Rules</b>'));
    }

    public function testEncodedMarkupIsRemovedToo(): void
    {
        $this->assertSame('alert(1)Title', MailText::plain('&lt;script&gt;alert(1)&lt;/script&gt;Title'));
    }

    public function testEntitiesBecomeCharacters(): void
    {
        $this->assertSame('Law & Society — “Rivers”', MailText::plain('Law &amp; Society &mdash; &ldquo;Rivers&rdquo;'));
    }

    public function testPlainTextStaysAsItIs(): void
    {
        $this->assertSame("Anne O'Brien", MailText::plain("  Anne O'Brien "));
    }
}
