<?php

/**
 * @file classes/volume/DeadlineMover.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DeadlineMover
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Applies the timeline's chapter deadline: it becomes the volume
 *        deadline (deadline_default), and chapters that follow the volume
 *        deadline can move with it.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\ProposalRepository;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;

class DeadlineMover
{
    /**
     * @return int number of chapters moved
     */
    public function apply(Proposal $proposal, ?string $newDeadline, bool $moveChapters): int
    {
        $previous = $proposal->deadlineDefault;
        if ($newDeadline === null || $newDeadline === $previous) {
            return 0;
        }
        $proposal->deadlineDefault = $newDeadline;
        (new ProposalRepository())->save($proposal);
        if (!$moveChapters) {
            return 0;
        }

        $states = new ChapterStateRepository();
        $moved = 0;
        foreach ($this->eligible($proposal) as $row) {
            if (!DeadlineFollow::follows($row->state->deadline, $previous)) {
                continue;
            }
            $row->state->deadline = $newDeadline;
            // The reminder belongs to the old date; the new one gets its own.
            $row->state->reminderSent = null;
            $states->save($row->state);
            $moved++;
        }

        return $moved;
    }

    /**
     * For the checkbox label: chapters that would move, and chapters that
     * keep a deadline of their own.
     *
     * @return array{follow: int, own: int}
     */
    public function counts(Proposal $proposal): array
    {
        $counts = ['follow' => 0, 'own' => 0];
        foreach ($this->eligible($proposal) as $row) {
            $counts[DeadlineFollow::follows($row->state->deadline, $proposal->deadlineDefault) ? 'follow' : 'own']++;
        }

        return $counts;
    }

    /**
     * Chapters whose deadline still matters: open and not yet delivered.
     *
     * @return ChapterRow[]
     */
    protected function eligible(Proposal $proposal): array
    {
        return array_values(array_filter(
            (new VolumeOverview())->chapters($proposal),
            fn (ChapterRow $row) => $row->state
                && !$row->isSettled()
                && !$row->chapterSubmissionId
                && in_array($row->contribution(), ChapterState::beforeDelivery(), true)
        ));
    }
}
