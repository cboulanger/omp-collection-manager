<?php

/**
 * @file classes/ChapterStateRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterStateRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Persistence for per-chapter collection state.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class ChapterStateRepository
{
    private const TABLE = 'ocm_chapter_state';

    public function getByChapterId(int $chapterId): ?ChapterState
    {
        $row = DB::table(self::TABLE)->where('chapter_id', $chapterId)->first();
        return $row ? ChapterState::fromRow($row) : null;
    }

    public function create(int $chapterId, ?string $deadline = null, string $status = ChapterState::STATUS_INVITED): ChapterState
    {
        $now = Core::getCurrentDate();
        DB::table(self::TABLE)->updateOrInsert(
            ['chapter_id' => $chapterId],
            [
                'status' => $status,
                'deadline' => $deadline,
                'date_created' => $now,
                'date_modified' => $now,
            ]
        );
        return $this->getByChapterId($chapterId);
    }

    public function save(ChapterState $state): void
    {
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'status' => $state->status,
            'deadline' => $state->deadline,
            'v1_file_id' => $state->v1FileId,
            'reminder_sent' => $state->reminderSent,
            'overdue_count' => $state->overdueCount,
            'last_overdue' => $state->lastOverdue,
            'reminders_paused' => $state->remindersPaused,
            'declined_at' => $state->declinedAt,
            'cancelled_at' => $state->cancelledAt,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function setStatus(ChapterState $state, string $status): void
    {
        $now = Core::getCurrentDate();
        $state->status = $status;
        $update = ['status' => $status, 'date_modified' => $now];
        if ($status === ChapterState::STATUS_DECLINED) {
            $state->declinedAt = $now;
            $update['declined_at'] = $now;
        }
        if ($status === ChapterState::STATUS_CANCELLED) {
            $state->cancelledAt = $now;
            $update['cancelled_at'] = $now;
        }
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update($update);
    }

    public function setDeadline(ChapterState $state, ?string $deadline): void
    {
        $state->deadline = $deadline;
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'deadline' => $deadline,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function markReminderSent(ChapterState $state): void
    {
        $now = Core::getCurrentDate();
        $state->reminderSent = $now;
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'reminder_sent' => $now,
            'date_modified' => $now,
        ]);
    }

    public function registerOverdue(ChapterState $state): void
    {
        $now = Core::getCurrentDate();
        $state->overdueCount++;
        $state->lastOverdue = $now;
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'overdue_count' => $state->overdueCount,
            'last_overdue' => $now,
            'date_modified' => $now,
        ]);
    }

    public function pauseReminders(ChapterState $state, bool $paused = true): void
    {
        $state->remindersPaused = $paused;
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'reminders_paused' => $paused,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function attachFirstVersion(ChapterState $state, int $fileId): void
    {
        $state->v1FileId = $fileId;
        DB::table(self::TABLE)->where('chapter_id', $state->chapterId)->update([
            'v1_file_id' => $fileId,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function deleteForChapter(int $chapterId): void
    {
        DB::table(self::TABLE)->where('chapter_id', $chapterId)->delete();
    }

    /** @return ChapterState[] */
    public function getDueReminders(string $today, int $daysBefore): array
    {
        $until = date('Y-m-d', strtotime($today . " +{$daysBefore} days"));
        return DB::table(self::TABLE)
            ->whereNull('reminder_sent')
            ->where('reminders_paused', false)
            ->whereIn('status', [
                ChapterState::STATUS_INVITED,
                ChapterState::STATUS_ACCEPTED,
                ChapterState::STATUS_IN_PROGRESS,
            ])
            ->whereNotNull('deadline')
            ->where('deadline', '<=', $until)
            ->get()
            ->map(fn ($row) => ChapterState::fromRow($row))
            ->all();
    }
}
