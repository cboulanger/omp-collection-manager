<?php

/**
 * @file classes/volume/AnnouncementRecipients.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class AnnouncementRecipients
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Who gets an announcement by email: authors of open chapters who
 *        have already been invited, one message per email address (for
 *        their lowest-numbered chapter). An announcement is never anyone's
 *        first contact.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class AnnouncementRecipients
{
    /**
     * @param list<array{email: string, chapterNumber: int, linkKey: string, chapterId: int, name: string, invited: bool, settled: bool}> $candidates
     *
     * @return list<array{email: string, chapterNumber: int, linkKey: string, chapterId: int, name: string, invited: bool, settled: bool}>
     */
    public static function select(array $candidates): array
    {
        $byEmail = [];
        foreach ($candidates as $candidate) {
            $email = strtolower(trim($candidate['email']));
            if ($email === '' || !$candidate['invited'] || $candidate['settled']) {
                continue;
            }
            if (!isset($byEmail[$email]) || $candidate['chapterNumber'] < $byEmail[$email]['chapterNumber']) {
                $byEmail[$email] = $candidate;
            }
        }
        $selected = array_values($byEmail);
        usort($selected, fn ($a, $b) => $a['chapterNumber'] <=> $b['chapterNumber']);

        return $selected;
    }
}
