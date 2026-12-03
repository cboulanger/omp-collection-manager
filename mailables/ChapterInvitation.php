<?php

/**
 * @file mailables/ChapterInvitation.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterInvitation
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Invitation to submit a chapter, sent by an editor, one per recipient.
 */

namespace APP\plugins\generic\ompCollectionManager\mailables;

use APP\plugins\generic\ompCollectionManager\classes\MailText;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\mail\traits\Sender;
use PKP\security\Role;

class ChapterInvitation extends Mailable
{
    use Configurable;
    use Recipient;
    use Sender;

    protected static ?string $name = 'mailable.ocmChapterInvitation.name';
    protected static ?string $description = 'mailable.ocmChapterInvitation.description';
    protected static ?string $emailTemplateKey = 'OCM_CHAPTER_INVITATION';
    protected static bool $supportsTemplates = true;
    protected static array $groupIds = [self::GROUP_SUBMISSION];
    protected static array $fromRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    protected Context $context;
    protected string $authorName;
    protected string $chapterTitle;
    protected string $chapterDeadline;
    protected string $invitationUrl;
    protected string $volumePageUrl;

    public function __construct(
        Context $context,
        string $authorName,
        string $chapterTitle,
        string $chapterDeadline,
        string $invitationUrl,
        string $volumePageUrl = ''
    ) {
        parent::__construct([$context]);

        $this->context = $context;
        $this->authorName = $authorName;
        $this->chapterTitle = $chapterTitle;
        $this->chapterDeadline = $chapterDeadline;
        $this->invitationUrl = $invitationUrl;
        $this->volumePageUrl = $volumePageUrl;
    }

    public function setData(?string $locale = null): void
    {
        parent::setData($locale);

        $this->addData([
            // Used in the subject and the HTML body: no markup in either.
            'authorName' => MailText::plain($this->authorName),
            'chapterTitle' => MailText::plain($this->chapterTitle),
            'chapterDeadline' => $this->chapterDeadline,
            'chapterInvitationUrl' => $this->invitationUrl,
            'volumePageUrl' => $this->volumePageUrl,
        ]);
    }
}
