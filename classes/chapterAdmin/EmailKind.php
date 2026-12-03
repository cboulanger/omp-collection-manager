<?php

/**
 * @file classes/chapterAdmin/EmailKind.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class EmailKind
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Which email the chapter page offers for one author: the invitation
 *        until that author has answered it, a general message afterwards.
 *        Judged per author, so a co-author who never answered keeps the
 *        invitation. Opening the link alone is not an answer.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\chapterAdmin;

class EmailKind
{
    public const INVITATION = 'invitation';
    public const MESSAGE = 'message';

    public static function for(bool $registered, bool $hasSubmission, bool $closed): string
    {
        return $registered || $hasSubmission || $closed ? self::MESSAGE : self::INVITATION;
    }
}
