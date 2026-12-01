<?php

/**
 * @file classes/ChapterUserRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterUserRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Persistence for chapter author links and one-click link keys.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class ChapterUserRepository
{
    private const TABLE = 'ocm_chapter_users';

    public function newLinkKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function create(int $chapterId, int $authorId, ?string $linkKey = null): ChapterUser
    {
        $existing = $this->getByChapterAndAuthor($chapterId, $authorId);
        if ($existing !== null) {
            return $existing;
        }

        $now = Core::getCurrentDate();
        $id = DB::table(self::TABLE)->insertGetId([
            'chapter_id' => $chapterId,
            'author_id' => $authorId,
            'link_key' => $linkKey ?? $this->newLinkKey(),
            'date_invited' => $now,
        ]);

        return $this->getById((int) $id);
    }

    public function getById(int $id): ?ChapterUser
    {
        $row = DB::table(self::TABLE)->where('chapter_user_id', $id)->first();
        return $row ? ChapterUser::fromRow($row) : null;
    }

    public function getByLinkKey(string $linkKey): ?ChapterUser
    {
        if ($linkKey === '') {
            return null;
        }
        $row = DB::table(self::TABLE)->where('link_key', $linkKey)->first();
        return $row ? ChapterUser::fromRow($row) : null;
    }

    public function getByChapterAndAuthor(int $chapterId, int $authorId): ?ChapterUser
    {
        $row = DB::table(self::TABLE)
            ->where('chapter_id', $chapterId)
            ->where('author_id', $authorId)
            ->first();
        return $row ? ChapterUser::fromRow($row) : null;
    }

    /** @return ChapterUser[] */
    public function getForChapter(int $chapterId): array
    {
        return DB::table(self::TABLE)
            ->where('chapter_id', $chapterId)
            ->get()
            ->map(fn ($row) => ChapterUser::fromRow($row))
            ->all();
    }

    /** @return ChapterUser[] */
    public function getForUser(int $userId): array
    {
        return DB::table(self::TABLE)
            ->where('user_id', $userId)
            ->get()
            ->map(fn ($row) => ChapterUser::fromRow($row))
            ->all();
    }

    public function attachInvitation(ChapterUser $chapterUser, int $invitationId): void
    {
        $chapterUser->invitationId = $invitationId;
        DB::table(self::TABLE)->where('chapter_user_id', $chapterUser->id)->update([
            'invitation_id' => $invitationId,
        ]);
    }

    public function attachUser(ChapterUser $chapterUser, int $userId): void
    {
        $now = Core::getCurrentDate();
        $chapterUser->userId = $userId;
        $chapterUser->dateRegistered = $now;
        DB::table(self::TABLE)->where('chapter_user_id', $chapterUser->id)->update([
            'user_id' => $userId,
            'date_registered' => $now,
        ]);
    }

    public function markOpened(ChapterUser $chapterUser): void
    {
        if ($chapterUser->dateFirstOpened !== null) {
            return;
        }
        $now = Core::getCurrentDate();
        $chapterUser->dateFirstOpened = $now;
        DB::table(self::TABLE)->where('chapter_user_id', $chapterUser->id)->update([
            'date_first_opened' => $now,
        ]);
    }

    public function deleteForChapter(int $chapterId): void
    {
        DB::table(self::TABLE)->where('chapter_id', $chapterId)->delete();
    }
}
