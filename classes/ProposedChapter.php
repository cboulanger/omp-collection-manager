<?php

/**
 * @file classes/ProposedChapter.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProposedChapter
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Chapter proposed in a proposal, before any submission chapter exists.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class ProposedChapter
{
    public int $id;
    public int $proposalId;
    public int $seq;
    /** @var array<string,string> */
    public array $title = [];
    /** @var array<string,string>|null */
    public ?array $abstract = null;
    public string $authorName = '';
    public string $authorEmail = '';
    public ?int $sampleFileId = null;
    public ?int $chapterId = null;

    public static function fromRow(object $row): self
    {
        $chapter = new self();
        $chapter->id = (int) $row->proposed_chapter_id;
        $chapter->proposalId = (int) $row->proposal_id;
        $chapter->seq = (int) $row->seq;
        $chapter->title = self::decodeLocalized($row->title);
        $chapter->abstract = $row->abstract === null ? null : self::decodeLocalized($row->abstract);
        $chapter->authorName = (string) $row->author_name;
        $chapter->authorEmail = (string) $row->author_email;
        $chapter->sampleFileId = $row->sample_file_id === null ? null : (int) $row->sample_file_id;
        $chapter->chapterId = $row->chapter_id === null ? null : (int) $row->chapter_id;
        return $chapter;
    }

    private static function decodeLocalized(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }
}
