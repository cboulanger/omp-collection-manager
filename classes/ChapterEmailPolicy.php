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

        $authorEmails = $this->authorEmails($submissionId, (int) $link->chapter_id);
        $to = array_map(fn (Address $a) => strtolower($a->getAddress()), $message->getTo());
        $request = Application::get()->getRequest();
        $sender = $request?->getUser();
        $sentBy = $sender?->getId();
        if (array_intersect($to, $authorEmails)) {
            // Only the book's correspondence list may read along, and only
            // when an editor of the book writes.
            $message->cc();
            $message->bcc();
            $this->addCorrespondents($message, (int) $link->book_submission_id, (int) $event->context->getId(), $to);
        }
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

    protected function addCorrespondents(\Symfony\Component\Mime\Email $message, int $bookId, int $contextId, array $to): void
    {
        // The sender is whoever the email is from (PKP rewrites From only
        // later, when sending), not whoever is logged in: a queued job may
        // run in another user's request.
        $correspondents = new Correspondents();
        $sender = Correspondents::senderByFrom(
            array_map(fn (Address $a) => $a->getAddress(), $message->getFrom()),
            $correspondents->candidates($bookId, $contextId)
        );
        if (!$sender) {
            return;
        }
        $addresses = Correspondents::addresses($correspondents->forBook($bookId, $contextId), $sender, $to, true);
        $toAddress = fn (array $person) => new Address($person['email'], $person['name']);
        if ($addresses['cc']) {
            $message->cc(...array_map($toAddress, $addresses['cc']));
        }
        if ($addresses['replyTo']) {
            $message->replyTo(...array_map($toAddress, $addresses['replyTo']));
        }
    }

    /**
     * @return string[] lower-cased e-mail addresses of the chapter's authors:
     *                  those assigned to the chapter submission and the
     *                  chapter's contributors, with or without an account
     */
    protected function authorEmails(int $submissionId, int $chapterId): array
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
        foreach ((new ChapterUserRepository())->getForChapter($chapterId) as $chapterUser) {
            $author = \APP\facades\Repo::author()->get($chapterUser->authorId);
            if ($author && trim((string) $author->getEmail()) !== '') {
                $emails[] = strtolower(trim((string) $author->getEmail()));
            }
        }

        return array_values(array_unique($emails));
    }
}
