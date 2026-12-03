<?php

/**
 * @file classes/chapterAdmin/ChapterDeadline.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterDeadline
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The deadline that applies to a chapter: its own, else the volume's.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\chapterAdmin;

use APP\plugins\generic\ompCollectionManager\classes\volume\DeadlineFollow;

class ChapterDeadline
{
    public static function effective(?string $own, ?string $volume): ?string
    {
        if ($own !== null && $own !== '') {
            return $own;
        }

        return $volume !== null && $volume !== '' ? $volume : null;
    }

    public static function isOwn(?string $own, ?string $volume): bool
    {
        return !DeadlineFollow::follows($own, $volume);
    }
}
