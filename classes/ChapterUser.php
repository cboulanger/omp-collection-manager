<?php

/**
 * @file classes/ChapterUser.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterUser
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Link between a chapter author, a user account and a one-click link.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class ChapterUser
{
    public int $id;
    public int $chapterId;
    public int $authorId;
    public ?int $userId = null;
    public ?int $invitationId = null;
    public string $linkKey;
    public ?string $dateInvited = null;
    public ?string $dateFirstOpened = null;
    public ?string $dateRegistered = null;

    public static function fromRow(object $row): self
    {
        $link = new self();
        $link->id = (int) $row->chapter_user_id;
        $link->chapterId = (int) $row->chapter_id;
        $link->authorId = (int) $row->author_id;
        $link->userId = $row->user_id === null ? null : (int) $row->user_id;
        $link->invitationId = $row->invitation_id === null ? null : (int) $row->invitation_id;
        $link->linkKey = (string) $row->link_key;
        $link->dateInvited = $row->date_invited;
        $link->dateFirstOpened = $row->date_first_opened;
        $link->dateRegistered = $row->date_registered;
        return $link;
    }

    public function isRegistered(): bool
    {
        return $this->userId !== null;
    }

    public function hasBeenOpened(): bool
    {
        return $this->dateFirstOpened !== null;
    }
}
