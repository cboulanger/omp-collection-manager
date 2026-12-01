<?php

/**
 * @file classes/ChapterState.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterState
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Collection state of a chapter after the proposal has been accepted.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class ChapterState
{
    public const STATUS_INVITED = 'invited';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_REVIEWED = 'reviewed';

    public int $chapterId;
    public string $status = self::STATUS_INVITED;
    public ?string $deadline = null;
    public ?int $v1FileId = null;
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
        $state->status = (string) $row->status;
        $state->deadline = $row->deadline;
        $state->v1FileId = $row->v1_file_id === null ? null : (int) $row->v1_file_id;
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

    public static function statuses(): array
    {
        return [
            self::STATUS_INVITED,
            self::STATUS_ACCEPTED,
            self::STATUS_DECLINED,
            self::STATUS_CANCELLED,
            self::STATUS_IN_PROGRESS,
            self::STATUS_SUBMITTED,
            self::STATUS_REVIEWED,
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_DECLINED, self::STATUS_CANCELLED, self::STATUS_REVIEWED], true);
    }

    public function wantsReminders(): bool
    {
        return !$this->isTerminal() && !$this->remindersPaused;
    }
}
