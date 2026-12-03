<?php

/**
 * @file classes/ChapterState.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterState
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Contribution track of a chapter: whether and how far the author has
 *        committed to delivering it. The review track is read from the
 *        chapter submission (see ChapterReviewStatus).
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class ChapterState
{
    /** Invitation prepared or sent; link not opened yet. */
    public const INVITED = 'invited';
    /** The author opened the one-click link but has no account yet. */
    public const OPENED = 'opened';
    /** The author has an account linked to the chapter. */
    public const COMMITTED = 'committed';
    /** The author has started working on the chapter page. */
    public const WRITING = 'writing';
    /** The first version is uploaded; the chapter submission exists. */
    public const DELIVERED = 'delivered';
    /** The author declined the invitation. */
    public const DECLINED = 'declined';
    /** The author withdrew after committing. */
    public const WITHDRAWN = 'withdrawn';

    public int $chapterId;
    public string $contribution = self::INVITED;
    public ?string $deadline = null;
    public ?string $reminderSent = null;
    public int $overdueCount = 0;
    public ?string $lastOverdue = null;
    public bool $remindersPaused = false;
    public ?string $declinedAt = null;
    public ?string $cancelledAt = null;
    public string $dateCreated;
    public string $dateModified;

    public static function fromRow(object $row): self
    {
        $state = new self();
        $state->chapterId = (int) $row->chapter_id;
        $state->contribution = (string) $row->contribution;
        $state->deadline = $row->deadline;
        $state->reminderSent = $row->reminder_sent;
        $state->overdueCount = (int) $row->overdue_count;
        $state->lastOverdue = $row->last_overdue;
        $state->remindersPaused = (bool) $row->reminders_paused;
        $state->declinedAt = $row->declined_at;
        $state->cancelledAt = $row->cancelled_at;
        $state->dateCreated = (string) $row->date_created;
        $state->dateModified = (string) $row->date_modified;
        return $state;
    }

    public static function contributions(): array
    {
        return [
            self::INVITED,
            self::OPENED,
            self::COMMITTED,
            self::WRITING,
            self::DELIVERED,
            self::DECLINED,
            self::WITHDRAWN,
        ];
    }

    /** Values that still wait for the author to deliver a first version. */
    public static function beforeDelivery(): array
    {
        return [self::INVITED, self::OPENED, self::COMMITTED, self::WRITING];
    }

    public function isClosed(): bool
    {
        return in_array($this->contribution, [self::DECLINED, self::WITHDRAWN], true);
    }

    public function isDelivered(): bool
    {
        return $this->contribution === self::DELIVERED;
    }

    public function isOverdue(?string $today = null): bool
    {
        return $this->deadline !== null
            && in_array($this->contribution, self::beforeDelivery(), true)
            && $this->deadline < ($today ?? date('Y-m-d'));
    }

    /** A new deadline gets its own reminders. */
    public function resetReminders(): void
    {
        $this->reminderSent = null;
        $this->overdueCount = 0;
        $this->lastOverdue = null;
    }

    public function wantsReminders(): bool
    {
        return in_array($this->contribution, self::beforeDelivery(), true) && !$this->remindersPaused;
    }
}
