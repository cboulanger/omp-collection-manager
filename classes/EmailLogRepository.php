<?php

/**
 * @file classes/EmailLogRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class EmailLogRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Audit trail for messages the plugin sent, refused to send, or suppressed.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class EmailLogRepository
{
    public const EVENT_INVITATION = 'chapter_invitation';
    public const EVENT_REMINDER = 'chapter_reminder';
    public const EVENT_OVERDUE = 'chapter_overdue';
    public const EVENT_DECLINE = 'chapter_declined';
    public const EVENT_CANCEL = 'chapter_cancelled';
    public const EVENT_ANNOUNCEMENT = 'volume_announcement';
    public const EVENT_MESSAGE = 'chapter_message';

    public function log(
        string $event,
        string $recipient,
        bool $suppressed,
        ?string $mailable = null,
        ?int $sentBy = null,
        ?int $submissionId = null,
        ?int $chapterId = null
    ): int {
        return DB::table('ocm_email_log')->insertGetId([
            'event' => $event,
            'mailable' => $mailable === null ? null : mb_substr($mailable, 0, 255),
            'recipient' => $recipient,
            'sent_by' => $sentBy,
            'date_sent' => $suppressed ? null : Core::getCurrentDate(),
            'suppressed' => $suppressed,
            'submission_id' => $submissionId,
            'chapter_id' => $chapterId,
        ]);
    }

    public function wasSent(string $event, int $chapterId, string $recipient): bool
    {
        return DB::table('ocm_email_log')
            ->where('event', $event)
            ->where('chapter_id', $chapterId)
            ->whereRaw('LOWER(recipient) = ?', [mb_strtolower(trim($recipient))])
            ->where('suppressed', false)
            ->exists();
    }

    public function delete(int $logId): void
    {
        DB::table('ocm_email_log')->where('log_id', $logId)->delete();
    }

    /** When the event was first sent (not suppressed) to the address, or null. */
    public function firstSent(string $event, int $chapterId, string $recipient): ?string
    {
        $date = DB::table('ocm_email_log')
            ->where('event', $event)
            ->where('chapter_id', $chapterId)
            ->whereRaw('LOWER(recipient) = ?', [mb_strtolower(trim($recipient))])
            ->where('suppressed', false)
            ->min('date_sent');

        return $date === null ? null : (string) $date;
    }

    /**
     * @return array<int, object>
     */
    public function getForChapter(int $chapterId): array
    {
        return DB::table('ocm_email_log')
            ->where('chapter_id', $chapterId)
            ->orderBy('log_id')
            ->get()
            ->all();
    }
}
