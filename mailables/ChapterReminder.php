<?php

/**
 * @file mailables/ChapterReminder.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterReminder
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The automatic reminder to a chapter author before the chapter
 *        deadline. Sent by the press, not by a person.
 */

namespace APP\plugins\generic\ompCollectionManager\mailables;

use APP\plugins\generic\ompCollectionManager\classes\MailText;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\security\Role;

class ChapterReminder extends Mailable
{
    use Configurable;
    use Recipient;

    protected static ?string $name = 'mailable.ocmChapterReminder.name';
    protected static ?string $description = 'mailable.ocmChapterReminder.description';
    protected static ?string $emailTemplateKey = 'OCM_CHAPTER_REMINDER';
    protected static bool $supportsTemplates = true;
    protected static array $groupIds = [self::GROUP_SUBMISSION];
    protected static array $fromRoleIds = [self::FROM_SYSTEM];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    public function __construct(
        protected Context $context,
        protected string $authorName,
        protected string $chapterTitle,
        protected string $chapterDeadline,
        protected string $chapterUrl,
        protected string $bookTitle
    ) {
        parent::__construct([$context]);
    }

    public function setData(?string $locale = null): void
    {
        parent::setData($locale);

        $this->addData([
            // Used in the subject and the HTML body: no markup in either.
            'authorName' => MailText::plain($this->authorName),
            'chapterTitle' => MailText::plain($this->chapterTitle),
            'chapterDeadline' => $this->chapterDeadline,
            'chapterUrl' => $this->chapterUrl,
            'bookTitle' => MailText::plain($this->bookTitle),
        ]);
    }
}
