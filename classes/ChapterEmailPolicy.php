<?php

/**
 * @file classes/ChapterEmailPolicy.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterEmailPolicy
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Applies the plugin's email rules to mail that core sends about a
 *        chapter submission (decisions, review requests, reminders).
 *
 * Core mail on a chapter submission is composed by an editor in the decision
 * or reviewer forms (R2) or is a core reviewer reminder. This listener adds
 * what core does not guarantee:
 *  - the press-wide suppression setting also stops it, and
 *  - a message to a chapter author never carries Cc or Bcc recipients (R3),
 * and writes every message to ocm_email_log with the book and chapter.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\core\Application;
use PKP\observers\events\MessageSendingFromContext;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use Symfony\Component\Mime\Address;

class ChapterEmailPolicy
{
    public const EVENT = 'chapter_workflow';

    public function handle(MessageSendingFromContext $event): ?bool
    {
        $submissionId = (int) ($event->data['submissionId'] ?? 0);
        if (!$submissionId) {
            return null;
        }
        $link = (new ChapterSubmissionRepository())->getBySubmissionId($submissionId);
        if (!$link) {
            return null;
        }

        $message = $event->message;
        $suppressed = Mailer::emailsSuppressed((int) $event->context->getId());

        $authorEmails = $this->authorEmails($submissionId);
        $to = array_map(fn (Address $a) => strtolower($a->getAddress()), $message->getTo());
        if (array_intersect($to, $authorEmails) && ($message->getCc() || $message->getBcc())) {
            $message->cc();
            $message->bcc();
        }

        $request = Application::get()->getRequest();
        $sentBy = $request?->getUser()?->getId();
        $log = new EmailLogRepository();
        foreach ($to as $recipient) {
            $log->log(
                self::EVENT,
                $recipient,
                $suppressed,
                (string) $message->getSubject(),
                $sentBy ? (int) $sentBy : null,
                (int) $link->book_submission_id,
                (int) $link->chapter_id
            );
        }

        return $suppressed ? false : null;
    }

    /** @return string[] lower-cased e-mail addresses of the chapter's authors */
    protected function authorEmails(int $submissionId): array
    {
        $userIds = StageAssignment::withSubmissionIds([$submissionId])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->get()
            ->pluck('user_id')
            ->all();
        $emails = [];
        foreach ($userIds as $userId) {
            $user = \APP\facades\Repo::user()->get((int) $userId);
            if ($user) {
                $emails[] = strtolower((string) $user->getEmail());
            }
        }

        return $emails;
    }
}
