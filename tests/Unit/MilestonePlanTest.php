<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use PHPUnit\Framework\TestCase;

class MilestonePlanTest extends TestCase
{
    private function m(?int $id, string $label): Milestone
    {
        return new Milestone($id, 0, $label, '2027-01-01', null, false);
    }

    public function testKnownIdsAreUpdatedNewRowsInsertedMissingIdsDeleted(): void
    {
        [$update, $insert, $delete] = MilestoneRepository::plan([1, 2, 3], [$this->m(3, 'c'), $this->m(null, 'new'), $this->m(1, 'a')]);
        $this->assertSame([3 => 0, 1 => 2], array_map(fn ($entry) => $entry[0], $update));
        $this->assertSame(['new'], array_map(fn ($entry) => $entry[1]->label, $insert));
        $this->assertSame([1], array_map(fn ($entry) => $entry[0], $insert));
        $this->assertSame([2], $delete);
    }

    public function testAnIdOfAnotherBookIsInsertedAsNew(): void
    {
        [$update, $insert, $delete] = MilestoneRepository::plan([1], [$this->m(99, 'foreign')]);
        $this->assertSame([], $update);
        $this->assertSame(['foreign'], array_map(fn ($entry) => $entry[1]->label, $insert));
        $this->assertSame([1], $delete);
    }

    public function testADuplicatedIdIsUpdatedOnceAndThenInserted(): void
    {
        [$update, $insert] = MilestoneRepository::plan([1], [$this->m(1, 'first'), $this->m(1, 'copy')]);
        $this->assertSame([1], array_keys($update));
        $this->assertSame(['copy'], array_map(fn ($entry) => $entry[1]->label, $insert));
    }
}
