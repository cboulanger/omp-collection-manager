<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeFileRepository;
use PHPUnit\Framework\TestCase;

class VolumeFileClipTest extends TestCase
{
    public function testLongTextIsClippedToTheColumnSizeInCharacters(): void
    {
        $this->assertSame(str_repeat('ö', 255), VolumeFileRepository::clip(str_repeat('ö', 300)));
    }

    public function testShortTextIsTrimmedOnly(): void
    {
        $this->assertSame('Word template', VolumeFileRepository::clip('  Word template '));
    }
}
