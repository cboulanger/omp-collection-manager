<?php

/**
 * @file classes/volume/Milestone.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Milestone
 * @ingroup plugins_generic_ompCollectionManager
 * @brief One entry of a volume's timeline: a real date or a free-text one
 *        ("Autumn 2027"). At most one milestone is the chapter deadline.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

final class Milestone
{
    public function __construct(
        public ?int $id,
        public int $seq,
        public string $label,
        public ?string $date,
        public ?string $dateText,
        public bool $isChapterDeadline,
        /** On an author's page: the date is the author's own deadline. */
        public bool $isOwnDeadline = false,
        /** With isOwnDeadline: the volume's date this deadline replaces, if any. */
        public ?string $volumeDate = null
    ) {
    }

    /** What the page shows as the milestone's date. */
    public function display(): string
    {
        return $this->date ?? (string) $this->dateText;
    }

    public static function fromRow(object $row): self
    {
        return new self(
            (int) $row->milestone_id,
            (int) $row->seq,
            (string) $row->label,
            $row->date ? substr((string) $row->date, 0, 10) : null,
            $row->date_text !== null && $row->date_text !== '' ? (string) $row->date_text : null,
            (bool) $row->is_chapter_deadline
        );
    }
}
