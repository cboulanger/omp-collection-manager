<?php

/**
 * @file mailables/VolumeAnnouncement.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeAnnouncement
 * @ingroup plugins_generic_ompCollectionManager
 * @brief An announcement of the volume editors, emailed to the chapter authors
 *        who have already been invited, one message per recipient.
 */

namespace APP\plugins\generic\ompCollectionManager\mailables;

use APP\plugins\generic\ompCollectionManager\classes\MailText;
use PKP\context\Context;
use PKP\mail\Mailable;
use PKP\mail\traits\Configurable;
use PKP\mail\traits\Recipient;
use PKP\mail\traits\Sender;
use PKP\security\Role;

class VolumeAnnouncement extends Mailable
{
    use Configurable;
    use Recipient;
    use Sender;

    protected static ?string $name = 'mailable.ocmVolumeAnnouncement.name';
    protected static ?string $description = 'mailable.ocmVolumeAnnouncement.description';
    protected static ?string $emailTemplateKey = 'OCM_VOLUME_ANNOUNCEMENT';
    protected static bool $supportsTemplates = true;
    protected static array $groupIds = [self::GROUP_SUBMISSION];
    protected static array $fromRoleIds = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR];
    protected static array $toRoleIds = [Role::ROLE_ID_AUTHOR];

    protected Context $context;
    protected string $authorName;
    protected string $bookTitle;
    protected string $announcement;
    protected string $volumePageUrl;

    public function __construct(
        Context $context,
        string $authorName,
        string $bookTitle,
        string $announcement,
        string $volumePageUrl
    ) {
        parent::__construct([$context]);

        $this->context = $context;
        $this->authorName = $authorName;
        $this->bookTitle = $bookTitle;
        $this->announcement = $announcement;
        $this->volumePageUrl = $volumePageUrl;
    }

    public function setData(?string $locale = null): void
    {
        parent::setData($locale);

        $this->addData([
            // Used in the subject and the HTML body: no markup in either.
            'authorName' => MailText::plain($this->authorName),
            'bookTitle' => MailText::plain($this->bookTitle),
            // The body is HTML; the announcement is plain text with line breaks.
            'announcement' => nl2br(htmlspecialchars($this->announcement, ENT_QUOTES, 'UTF-8'), false),
            'volumePageUrl' => $this->volumePageUrl,
        ]);
    }
}
