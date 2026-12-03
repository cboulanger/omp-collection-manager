<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\ProgressCounts;
use PHPUnit\Framework\TestCase;

class ProgressCountsTest extends TestCase
{
    public function testClosedChaptersAreLeftOut(): void
    {
        $counts = ProgressCounts::fromColumns([
            'invitation' => 3,
            'writing' => 3,
            'review' => 4,
            'accepted' => 1,
            'closed' => 2,
        ]);

        $this->assertSame(['total' => 11, 'notStarted' => 3, 'writing' => 3, 'review' => 4, 'accepted' => 1], $counts);
    }

    public function testMissingColumnsCountAsZero(): void
    {
        $this->assertSame(
            ['total' => 2, 'notStarted' => 0, 'writing' => 0, 'review' => 2, 'accepted' => 0],
            ProgressCounts::fromColumns(['review' => 2])
        );
    }
}
