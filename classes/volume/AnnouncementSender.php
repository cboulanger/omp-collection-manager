<?php

/**
 * @file classes/volume/AnnouncementSender.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class AnnouncementSender
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Emails an announcement to the chapter authors of a volume through
 *        the plugin's mail gateway: editor-approved, one message per author,
 *        logged.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\EmailLogRepository;
use APP\plugins\generic\ompCollectionManager\classes\Mailer;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\mailables\VolumeAnnouncement;
use PKP\context\Context;

class AnnouncementSender
{
    /**
     * The authors who would get the email, one entry per email address.
     *
     * @return list<array{email: string, chapterNumber: int, linkKey: string, chapterId: int, name: string, invited: bool, settled: bool, author: object}>
     */
    public function recipients(Proposal $proposal): array
    {
        $chapterUsers = new ChapterUserRepository();
        $log = new EmailLogRepository();
        $candidates = [];
        foreach ((new VolumeOverview())->chapters($proposal) as $row) {
            foreach ($chapterUsers->getForChapter($row->chapterId) as $chapterUser) {
                $author = Repo::author()->get($chapterUser->authorId);
                if (!$author) {
                    continue;
                }
                $email = (string) $author->getEmail();
                $candidates[] = [
                    'email' => $email,
                    'chapterNumber' => $row->number,
                    'linkKey' => $chapterUser->linkKey,
                    'chapterId' => $row->chapterId,
                    'name' => (string) $author->getFullName(),
                    // An author who has opened the link has the invitation,
                    // even if their address changed since it was sent.
                    'invited' => $email !== '' && (
                        ($row->state && $row->state->contribution !== ChapterState::INVITED)
                        || $log->wasSent(EmailLogRepository::EVENT_INVITATION, $row->chapterId, $email)
                    ),
                    'settled' => $row->column() === ChapterRow::COLUMN_CLOSED,
                    'author' => $author,
                ];
            }
        }

        return AnnouncementRecipients::select($candidates);
    }

    /**
     * @param callable(string): string $volumePageUrl link key => URL of the volume page
     *
     * @return int messages sent (suppressed ones are logged, not counted)
     */
    public function send(Context $context, int $senderId, Proposal $proposal, string $bookTitle, string $body, callable $volumePageUrl): int
    {
        $mailer = new Mailer((int) $context->getId(), $senderId);
        $sent = 0;
        foreach ($this->recipients($proposal) as $recipient) {
            $sent += $mailer->sendEditorApproved(
                new VolumeAnnouncement($context, $recipient['name'], $bookTitle, $body, $volumePageUrl($recipient['linkKey'])),
                [$recipient['author']],
                EmailLogRepository::EVENT_ANNOUNCEMENT,
                $proposal->submissionId,
                $recipient['chapterId']
            );
        }

        return $sent;
    }
}
