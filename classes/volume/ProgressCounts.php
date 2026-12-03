<?php

/**
 * @file classes/volume/ProgressCounts.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProgressCounts
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Anonymous progress of a volume for its authors: how many chapters
 *        are in each stage. Closed chapters are left out entirely.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class ProgressCounts
{
    /**
     * @param array<string, int> $columnCounts chapters per board column
     *
     * @return array{total: int, notStarted: int, writing: int, review: int, accepted: int}
     */
    public static function fromColumns(array $columnCounts): array
    {
        $counts = [
            'notStarted' => (int) ($columnCounts['invitation'] ?? 0),
            'writing' => (int) ($columnCounts['writing'] ?? 0),
            'review' => (int) ($columnCounts['review'] ?? 0),
            'accepted' => (int) ($columnCounts['accepted'] ?? 0),
        ];

        return ['total' => array_sum($counts)] + $counts;
    }
}
