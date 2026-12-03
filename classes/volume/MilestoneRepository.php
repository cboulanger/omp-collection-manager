<?php

/**
 * @file classes/volume/MilestoneRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MilestoneRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The timeline of a volume. The form edits all rows at once, so the
 *        timeline is replaced as a whole.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use Illuminate\Support\Facades\DB;

class MilestoneRepository
{
    private const TABLE = 'ocm_volume_milestones';

    /** @return Milestone[] in seq order */
    public function forBook(int $bookId): array
    {
        return DB::table(self::TABLE)
            ->where('submission_id', $bookId)
            ->orderBy('seq')
            ->orderBy('milestone_id')
            ->get()
            ->map(fn ($row) => Milestone::fromRow($row))
            ->all();
    }

    /** @param Milestone[] $milestones in the order to keep */
    public function replace(int $bookId, array $milestones): void
    {
        DB::transaction(function () use ($bookId, $milestones) {
            DB::table(self::TABLE)->where('submission_id', $bookId)->delete();
            foreach (array_values($milestones) as $seq => $milestone) {
                DB::table(self::TABLE)->insert([
                    'submission_id' => $bookId,
                    'seq' => $seq,
                    'label' => trim($milestone->label),
                    'date' => $milestone->date,
                    'date_text' => $milestone->date === null ? $milestone->dateText : null,
                    'is_chapter_deadline' => $milestone->isChapterDeadline,
                ]);
            }
        });
    }

    public function deleteForBook(int $bookId): void
    {
        DB::table(self::TABLE)->where('submission_id', $bookId)->delete();
    }
}
