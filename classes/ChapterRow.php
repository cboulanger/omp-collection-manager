<?php

/**
 * @file classes/ChapterRow.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterRow
 * @ingroup plugins_generic_ompCollectionManager
 * @brief One chapter of a volume with both tracks, as shown on the chapters
 *        board and the author's chapter page.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;

class ChapterRow
{
    public const COLUMN_INVITATION = 'invitation';
    public const COLUMN_WRITING = 'writing';
    public const COLUMN_REVIEW = 'review';
    public const COLUMN_ACCEPTED = 'accepted';
    public const COLUMN_CLOSED = 'closed';

    public const COLUMNS = [
        self::COLUMN_INVITATION,
        self::COLUMN_WRITING,
        self::COLUMN_REVIEW,
        self::COLUMN_ACCEPTED,
        self::COLUMN_CLOSED,
    ];

    /** Steps of the author's stepper. */
    public const STEPS = ['invited', 'writing', 'review', 'revisions', 'accepted'];

    public int $chapterId;
    public int $number;
    public string $title = '';
    public string $authorName = '';
    /** @var string[] Names of the chapter's authors in the book, in their order; empty until any is entered. */
    public array $authorNames = [];
    public ?ChapterState $state = null;
    public ?ChapterUser $chapterUser = null;
    public ?int $chapterSubmissionId = null;
    public ?int $rolledUpFileId = null;
    public ChapterReviewStatus $review;

    public function contribution(): string
    {
        return $this->state?->contribution ?? ChapterState::INVITED;
    }

    public function column(): string
    {
        if (in_array($this->contribution(), [ChapterState::DECLINED, ChapterState::WITHDRAWN], true)
            || $this->review->status === ChapterReviewStatus::DECLINED) {
            return self::COLUMN_CLOSED;
        }
        if ($this->review->status === ChapterReviewStatus::ACCEPTED) {
            return self::COLUMN_ACCEPTED;
        }
        if (in_array($this->review->status, ChapterReviewStatus::AUTHOR_TURN, true)) {
            return self::COLUMN_WRITING;
        }
        if ($this->chapterSubmissionId) {
            return self::COLUMN_REVIEW;
        }
        if ($this->contribution() === ChapterState::WRITING) {
            return self::COLUMN_WRITING;
        }

        return self::COLUMN_INVITATION;
    }

    /** Accepted or closed: does not block the roll-up. */
    public function isSettled(): bool
    {
        return in_array($this->column(), [self::COLUMN_ACCEPTED, self::COLUMN_CLOSED], true);
    }

    public function isOverdue(): bool
    {
        if ($this->chapterSubmissionId && !in_array($this->review->status, ChapterReviewStatus::AUTHOR_TURN, true)) {
            return false;
        }

        return $this->state?->deadline !== null
            && !$this->isSettled()
            && $this->state->deadline < date('Y-m-d');
    }

    /** Days until (positive) or since (negative) the deadline. */
    public function daysLeft(): ?int
    {
        if (!$this->state?->deadline) {
            return null;
        }

        return Timeline::daysUntil($this->state->deadline, date('Y-m-d'));
    }

    /**
     * Key of the short label on a board card or the author's task card:
     * the combination of both tracks that matters right now.
     */
    public function labelKey(): string
    {
        if ($this->column() === self::COLUMN_CLOSED) {
            return $this->review->status === ChapterReviewStatus::DECLINED ? 'review.declined' : 'contribution.' . $this->contribution();
        }
        if ($this->chapterSubmissionId) {
            return 'review.' . $this->review->status;
        }

        return 'contribution.' . $this->contribution();
    }

    /** Index of the current step in STEPS. */
    public function step(): int
    {
        return match (true) {
            $this->review->status === ChapterReviewStatus::ACCEPTED => 4,
            in_array($this->review->status, [
                ChapterReviewStatus::REVISIONS_REQUESTED,
                ChapterReviewStatus::RESUBMIT,
            ], true) => 3,
            (bool) $this->chapterSubmissionId => 2,
            in_array($this->contribution(), [ChapterState::COMMITTED, ChapterState::WRITING], true) => 1,
            default => 0,
        };
    }
}
