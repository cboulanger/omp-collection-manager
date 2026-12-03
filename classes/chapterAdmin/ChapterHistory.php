<?php

/**
 * @file classes/chapterAdmin/ChapterHistory.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterHistory
 * @ingroup plugins_generic_ompCollectionManager
 * @brief What happened to a chapter so far, newest first: the emails in the
 *        plugin's email log and the dates on the chapter's author links and
 *        state. "linkCreated" is when the one-click link was made (also at
 *        adoption), not when an email went out.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\chapterAdmin;

use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;

class ChapterHistory
{
    /** Email log events => history events */
    public const LOG_EVENTS = [
        'chapter_invitation' => 'invitation',
        'chapter_reminder' => 'reminder',
        'chapter_overdue' => 'overdue',
        'chapter_declined' => 'declined',
        'chapter_cancelled' => 'cancelled',
        'volume_announcement' => 'announcement',
        'chapter_message' => 'message',
    ];

    /**
     * @param object[] $logRows rows of ocm_email_log
     * @param ChapterUser[] $chapterUsers
     * @param object[] $records rows of ocm_chapter_records; a record that
     *        points to a log row (log_id) replaces that row in the history
     *
     * @return array<int, array{date: ?string, event: string, who: string, sentBy: ?int, suppressed: bool, title: ?string, body: ?string, source: ?string, chapterUserId: ?int}>
     */
    public static function build(array $logRows, array $chapterUsers, ?string $declinedAt, ?string $cancelledAt, array $records = []): array
    {
        $entries = [];
        $add = function (?string $date, string $event, string $who = '', ?int $sentBy = null, bool $suppressed = false, array $record = []) use (&$entries) {
            $entries[] = [
                'date' => $date ?: null,
                'event' => $event,
                'who' => $who,
                'sentBy' => $sentBy,
                'suppressed' => $suppressed,
                'title' => $record['title'] ?? null,
                'body' => $record['body'] ?? null,
                'source' => $record['source'] ?? null,
                'chapterUserId' => $record['chapterUserId'] ?? null,
            ];
        };
        $recordedLogIds = [];
        foreach ($records as $record) {
            if ($record->log_id !== null) {
                $recordedLogIds[(int) $record->log_id] = true;
            }
            $add(
                $record->date_event,
                'record',
                '',
                $record->created_by === null ? null : (int) $record->created_by,
                $record->delivery === 'suppressed',
                [
                    'title' => (string) $record->title,
                    'body' => (string) $record->body,
                    'source' => (string) $record->source,
                    'chapterUserId' => $record->chapter_user_id === null ? null : (int) $record->chapter_user_id,
                ]
            );
        }
        foreach ($logRows as $row) {
            if (isset($row->log_id) && isset($recordedLogIds[(int) $row->log_id])) {
                continue;
            }
            $add(
                $row->date_sent,
                self::LOG_EVENTS[$row->event] ?? (string) $row->event,
                (string) $row->recipient,
                $row->sent_by === null ? null : (int) $row->sent_by,
                (bool) $row->suppressed
            );
        }
        foreach ($chapterUsers as $user) {
            if ($user->dateInvited) {
                $add($user->dateInvited, 'linkCreated');
            }
            if ($user->dateFirstOpened) {
                $add($user->dateFirstOpened, 'opened');
            }
            if ($user->dateRegistered) {
                $add($user->dateRegistered, 'registered');
            }
        }
        if ($declinedAt) {
            $add($declinedAt, 'declinedState');
        }
        if ($cancelledAt) {
            $add($cancelledAt, 'cancelledState');
        }

        // Newest first; entries without a date (logged only) last, in log order.
        $indexed = array_map(null, array_keys($entries), $entries);
        usort($indexed, function (array $a, array $b) {
            [$ia, $ea] = $a;
            [$ib, $eb] = $b;
            if ($ea['date'] === null || $eb['date'] === null) {
                return [$ea['date'] === null, $ia] <=> [$eb['date'] === null, $ib];
            }
            return [$eb['date'], $ib] <=> [$ea['date'], $ia];
        });

        return array_column($indexed, 1);
    }
}
