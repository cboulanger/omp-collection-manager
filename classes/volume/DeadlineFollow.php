<?php

/**
 * @file classes/volume/DeadlineFollow.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DeadlineFollow
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Whether a chapter follows the volume deadline when it changes. A
 *        chapter without a deadline, or with exactly the old volume deadline,
 *        follows; any other date is the chapter's own and stays.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class DeadlineFollow
{
    public static function follows(?string $chapterDeadline, ?string $previousVolumeDeadline): bool
    {
        if ($chapterDeadline === null || $chapterDeadline === '') {
            return true;
        }

        return $previousVolumeDeadline !== null && $chapterDeadline === $previousVolumeDeadline;
    }
}
