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
    /**
     * Saves the timeline in the given order. Milestones keep their id, so
     * calendar entries (UID ocm-{id}) stay the same across saves.
     *
     * @param Milestone[] $milestones
     */
    public function replace(int $bookId, array $milestones): void
    {
        DB::transaction(function () use ($bookId, $milestones) {
            $existing = DB::table(self::TABLE)->where('submission_id', $bookId)->pluck('milestone_id')->map(fn ($id) => (int) $id)->all();
            [$update, $insert, $delete] = self::plan($existing, $milestones);
            if ($delete) {
                DB::table(self::TABLE)->where('submission_id', $bookId)->whereIn('milestone_id', $delete)->delete();
            }
            foreach ($update as $id => [$seq, $milestone]) {
                DB::table(self::TABLE)->where('submission_id', $bookId)->where('milestone_id', $id)->update(self::columns($seq, $milestone));
            }
            foreach ($insert as [$seq, $milestone]) {
                DB::table(self::TABLE)->insert(['submission_id' => $bookId] + self::columns($seq, $milestone));
            }
        });
    }

    /**
     * Which rows to update, insert and delete. Only ids the book already has
     * are updated, each once; anything else is inserted.
     *
     * @param int[] $existingIds
     * @param Milestone[] $milestones in the order to save
     *
     * @return array{0: array<int, array{0: int, 1: Milestone}>, 1: list<array{0: int, 1: Milestone}>, 2: list<int>}
     *         [id => [seq, milestone]], [[seq, milestone]], ids to delete
     */
    public static function plan(array $existingIds, array $milestones): array
    {
        $update = [];
        $insert = [];
        foreach (array_values($milestones) as $seq => $milestone) {
            if ($milestone->id !== null && in_array($milestone->id, $existingIds, true) && !isset($update[$milestone->id])) {
                $update[$milestone->id] = [$seq, $milestone];
            } else {
                $insert[] = [$seq, $milestone];
            }
        }

        return [$update, $insert, array_values(array_diff($existingIds, array_keys($update)))];
    }

    protected static function columns(int $seq, Milestone $milestone): array
    {
        return [
            'seq' => $seq,
            'label' => trim($milestone->label),
            'date' => $milestone->date,
            'date_text' => $milestone->date === null ? $milestone->dateText : null,
            'is_chapter_deadline' => $milestone->isChapterDeadline,
        ];
    }

    public function deleteForBook(int $bookId): void
    {
        DB::table(self::TABLE)->where('submission_id', $bookId)->delete();
    }
}
