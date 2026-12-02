<?php

/**
 * @file classes/ChapterSubmissionRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterSubmissionRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Links between a book chapter and the hidden submission that carries
 *        its review (ocm_chapter_submissions).
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class ChapterSubmissionRepository
{
    public const TABLE = 'ocm_chapter_submissions';

    public function getByChapterId(int $chapterId): ?object
    {
        return DB::table(self::TABLE)->where('chapter_id', $chapterId)->first();
    }

    public function getBySubmissionId(int $submissionId): ?object
    {
        return DB::table(self::TABLE)->where('submission_id', $submissionId)->first();
    }

    public function isChapterSubmission(int $submissionId): bool
    {
        return DB::table(self::TABLE)->where('submission_id', $submissionId)->exists();
    }

    /** @return array<int, object> chapter_id => row */
    public function getForBook(int $bookSubmissionId): array
    {
        return DB::table(self::TABLE)
            ->where('book_submission_id', $bookSubmissionId)
            ->get()
            ->keyBy('chapter_id')
            ->all();
    }

    public function add(int $chapterId, int $submissionId, int $bookSubmissionId): void
    {
        DB::table(self::TABLE)->insert([
            'chapter_id' => $chapterId,
            'submission_id' => $submissionId,
            'book_submission_id' => $bookSubmissionId,
            'date_spawned' => Core::getCurrentDate(),
        ]);
    }

    public function markRolledUp(int $chapterId, int $bookFileId): void
    {
        DB::table(self::TABLE)->where('chapter_id', $chapterId)->update([
            'date_rolled_up' => Core::getCurrentDate(),
            'rolled_up_file_id' => $bookFileId,
        ]);
    }

    public function deleteForBook(int $bookSubmissionId): void
    {
        DB::table(self::TABLE)->where('book_submission_id', $bookSubmissionId)->delete();
    }
}
