<?php

/**
 * @file classes/volume/AnnouncementRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class AnnouncementRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Announcements of the volume editors. The newest is the current
 *        one; earlier ones stay as history.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class AnnouncementRepository
{
    private const TABLE = 'ocm_volume_announcements';

    /** @return list<object> newest first */
    public function forBook(int $bookId): array
    {
        return DB::table(self::TABLE)
            ->where('submission_id', $bookId)
            ->orderByDesc('date_posted')
            ->orderByDesc('announcement_id')
            ->get()
            ->all();
    }

    public function post(int $bookId, string $body, int $userId): int
    {
        return (int) DB::table(self::TABLE)->insertGetId([
            'submission_id' => $bookId,
            'body' => $body,
            'date_posted' => Core::getCurrentDate(),
            'posted_by' => $userId,
            'emailed' => false,
        ], 'announcement_id');
    }

    public function markEmailed(int $announcementId): void
    {
        DB::table(self::TABLE)->where('announcement_id', $announcementId)->update(['emailed' => true]);
    }

    public function deleteForBook(int $bookId): void
    {
        DB::table(self::TABLE)->where('submission_id', $bookId)->delete();
    }
}
