<?php

/**
 * @file mailables/ChapterMessage.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterMessage
 * @ingroup plugins_generic_ompCollectionManager
 * @brief A message from the volume editors to one chapter author, written on
 *        the chapter page once the author has answered the invitation.
 */

namespace APP\plugins\generic\ompCollectionManager\mailables;

use APP\plugins\generic\ompCollectionManager\classes\MailText;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\mail\traits\Sender;
use PKP\security\Role;

class ChapterMessage extends Mailable
{
    use Configurable;
    use Recipient;
    use Sender;

    protected static ?string $name = 'mailable.ocmChapterMessage.name';
    protected static ?string $description = 'mailable.ocmChapterMessage.description';
    protected static ?string $emailTemplateKey = 'OCM_CHAPTER_MESSAGE';
    protected static bool $supportsTemplates = true;
    protected static array $groupIds = [self::GROUP_SUBMISSION];
    protected static array $fromRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    protected Context $context;
    protected string $authorName;
    protected string $chapterTitle;
    protected string $chapterUrl;

    public function __construct(Context $context, string $authorName, string $chapterTitle, string $chapterUrl)
    {
        parent::__construct([$context]);

        $this->context = $context;
        $this->authorName = $authorName;
        $this->chapterTitle = $chapterTitle;
        $this->chapterUrl = $chapterUrl;
    }

    public function setData(?string $locale = null): void
    {
        parent::setData($locale);

        $this->addData([
            // Used in the subject and the HTML body: no markup in either.
            'authorName' => MailText::plain($this->authorName),
            'chapterTitle' => MailText::plain($this->chapterTitle),
            'chapterUrl' => $this->chapterUrl,
        ]);
    }
}
