<?php

/**
 * @file classes/ChapterRecordRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterRecordRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The record of a chapter: emails sent from the chapter page and
 *        emails or notes the volume editors paste in, kept to reconstruct
 *        what passed between them and the author. Entries are only ever
 *        added, never changed or deleted. Bodies are sanitized HTML.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\core\PKPString;

class ChapterRecordRepository
{
    public const TABLE = 'ocm_chapter_records';

    public const SOURCE_INVITATION = 'invitation';
    public const SOURCE_MESSAGE = 'message';
    public const SOURCE_MANUAL = 'manual';

    public const DELIVERY_SENT = 'sent';
    public const DELIVERY_SUPPRESSED = 'suppressed';

    public function add(
        int $chapterId,
        ?int $chapterUserId,
        string $source,
        string $title,
        string $dateEvent,
        string $bodyHtml,
        int $createdBy,
        ?int $logId = null,
        ?string $delivery = null
    ): int {
        return DB::table(self::TABLE)->insertGetId([
            'chapter_id' => $chapterId,
            'chapter_user_id' => $chapterUserId,
            'source' => $source,
            'title' => mb_substr($title, 0, 255),
            'date_event' => $dateEvent,
            'body' => PKPString::stripUnsafeHtml($bodyHtml),
            'log_id' => $logId,
            'delivery' => $delivery,
            'created_by' => $createdBy,
            'date_created' => Core::getCurrentDate(),
        ], 'record_id');
    }

    /**
     * @return object[] oldest first
     */
    public function getForChapter(int $chapterId): array
    {
        return DB::table(self::TABLE)
            ->where('chapter_id', $chapterId)
            ->orderBy('date_event')
            ->orderBy('record_id')
            ->get()
            ->all();
    }
}
