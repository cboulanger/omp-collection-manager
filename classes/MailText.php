<?php

/**
 * @file classes/MailText.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MailText
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Names and titles for email variables. A variable is used in the
 *        plain-text subject and in the HTML body, so titles with inline
 *        markup (<i>) are reduced to their text.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class MailText
{
    /** Text without markup or entities, for the subject. */
    public static function plain(string $value): string
    {
        return trim(strip_tags(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
