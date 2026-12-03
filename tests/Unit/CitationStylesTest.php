<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\CitationStyles;
use PHPUnit\Framework\TestCase;

class CitationStylesTest extends TestCase
{
    private function csl(string $info): string
    {
        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<style xmlns="http://purl.org/net/xbiblio/csl" class="note" version="1.0">'
            . "<info>$info</info><citation><layout><text variable=\"title\"/></layout></citation></style>";
    }

    public function testParseReadsIdAndTitle(): void
    {
        [$style, $error] = CitationStyles::parse($this->csl(
            "<title>  Journal of\n  Law and Society </title><id>http://www.zotero.org/styles/jls</id>"
        ));
        $this->assertNull($error);
        $this->assertSame(['id' => 'http://www.zotero.org/styles/jls', 'title' => 'Journal of Law and Society'], $style);
    }

    public function testParseWithoutIdIsFine(): void
    {
        [$style] = CitationStyles::parse($this->csl('<title>House style</title>'));
        $this->assertSame(['id' => '', 'title' => 'House style'], $style);
    }

    public function testParseNeedsTitle(): void
    {
        $this->assertSame([null, 'settings.guidelines.style.noTitle'], CitationStyles::parse($this->csl('<id>x</id>')));
    }

    public function testParseRejectsOtherXml(): void
    {
        $invalid = [null, 'settings.guidelines.style.invalid'];
        $this->assertSame($invalid, CitationStyles::parse(''));
        $this->assertSame($invalid, CitationStyles::parse('not xml at all'));
        $this->assertSame($invalid, CitationStyles::parse('<style><info><title>No namespace</title></info></style>'));
        $this->assertSame($invalid, CitationStyles::parse('<html xmlns="http://purl.org/net/xbiblio/csl"><info><title>x</title></info></html>'));
    }

    public function testParseRejectsDoctype(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE style [<!ENTITY t "Expanded">]>'
            . '<style xmlns="http://purl.org/net/xbiblio/csl"><info><title>&t;</title></info></style>';
        $this->assertSame([null, 'settings.guidelines.style.invalid'], CitationStyles::parse($xml));
    }

    public function testParseRejectsHugeFiles(): void
    {
        $xml = $this->csl('<title>Big</title>' . str_repeat(' ', CitationStyles::MAX_BYTES));
        $this->assertSame([null, 'settings.guidelines.style.tooLarge'], CitationStyles::parse($xml));
    }

    public function testCustomKeys(): void
    {
        $this->assertSame('custom-12', CitationStyles::customKey(12));
        $this->assertSame(12, CitationStyles::customId('custom-12'));
        foreach (['apa', 'other', '', 'custom-', 'custom-0', 'custom-01', 'custom-1x', 'xcustom-1'] as $key) {
            $this->assertNull(CitationStyles::customId($key), $key);
        }
    }
}
