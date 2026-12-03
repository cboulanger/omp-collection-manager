<?php

/**
 * @file mailables/ChapterOverdueReminder.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterOverdueReminder
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The automatic reminder to a chapter author after a missed chapter
 *        deadline.
 */

namespace APP\plugins\generic\ompCollectionManager\mailables;

class ChapterOverdueReminder extends ChapterReminder
{
    protected static ?string $name = 'mailable.ocmChapterOverdue.name';
    protected static ?string $description = 'mailable.ocmChapterOverdue.description';
    protected static ?string $emailTemplateKey = 'OCM_CHAPTER_OVERDUE';
}
