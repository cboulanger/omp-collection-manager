<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\DeadlineFollow;
use PHPUnit\Framework\TestCase;

class DeadlineFollowTest extends TestCase
{
    public function testChapterWithoutDeadlineFollowsTheVolume(): void
    {
        $this->assertTrue(DeadlineFollow::follows(null, '2027-01-16'));
        $this->assertTrue(DeadlineFollow::follows('', null));
    }

    public function testChapterWithTheVolumeDeadlineFollowsIt(): void
    {
        $this->assertTrue(DeadlineFollow::follows('2027-01-16', '2027-01-16'));
    }

    public function testChapterWithItsOwnDeadlineKeepsIt(): void
    {
        $this->assertFalse(DeadlineFollow::follows('2027-02-01', '2027-01-16'));
        $this->assertFalse(DeadlineFollow::follows('2027-02-01', null));
    }
}
