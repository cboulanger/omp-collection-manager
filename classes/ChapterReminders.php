<?php

/**
 * @file classes/ChapterReminders.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterReminders
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Sends the deadline reminders that ReminderSchedule says are due,
 *        to every author of a chapter who was sent an invitation at least
 *        INVITATION_GRACE days ago. Runs without a logged-in user: it uses
 *        each press's primary locale and the press address as sender.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterDeadline;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterOverdueReminder;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterReminder;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PKP\context\Context;
use PKP\db\DAORegistry;
use PKP\facades\Locale;

class ChapterReminders
{
    protected ChapterStateRepository $states;
    protected EmailLogRepository $log;

    public function __construct()
    {
        $this->states = new ChapterStateRepository();
        $this->log = new EmailLogRepository();
    }

    /**
     * Every book with chapters that may still get reminders, in presses
     * where the plugin is enabled.
     *
     * @return int emails sent (or logged as suppressed)
     */
    public function run(string $today): int
    {
        $proposalIds = DB::table('ocm_chapter_state as s')
            ->join('ocm_proposed_chapters as pc', 'pc.chapter_id', '=', 's.chapter_id')
            ->whereIn('s.contribution', ChapterState::beforeDelivery())
            ->where('s.reminders_paused', false)
            ->distinct()
            ->pluck('pc.proposal_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $sent = 0;
        $proposals = new ProposalRepository();
        foreach ($proposalIds as $proposalId) {
            $proposal = $proposals->getById($proposalId);
            $book = $proposal ? Repo::submission()->get($proposal->submissionId) : null;
            $context = $book ? Application::getContextDAO()->getById((int) $book->getData('contextId')) : null;
            if (!$context || !$this->pluginEnabled((int) $context->getId())) {
                continue;
            }
            try {
                $sent += $this->forBook($proposal, $context, $today);
            } catch (\Throwable $e) {
                // One book must not stop the others.
                error_log("Chapter reminders for book {$proposal->submissionId} failed: " . $e->getMessage());
            }
        }

        return $sent;
    }

    public function forBook(Proposal $proposal, Context $context, string $today): int
    {
        $previousLocale = Locale::getLocale();
        $locale = $context->getPrimaryLocale();
        Locale::setLocale($locale);
        try {
            $sent = 0;
            foreach ((new VolumeOverview())->chapters($proposal) as $row) {
                $deadline = ChapterDeadline::effective($row->state?->deadline, $proposal->deadlineDefault);
                $kind = $row->state ? ReminderSchedule::due($row->state, $deadline, $today) : null;
                if ($kind) {
                    $sent += $this->forChapter($row, $proposal, $context, $kind, $deadline, $today, $locale);
                }
            }

            return $sent;
        } finally {
            Locale::setLocale($previousLocale);
        }
    }

    /** Send one reminder to the chapter's invited authors, then mark it. */
    protected function forChapter(ChapterRow $row, Proposal $proposal, Context $context, string $kind, string $deadline, string $today, string $locale): int
    {
        $bookTitle = (string) Repo::submission()->get($proposal->submissionId)?->getCurrentPublication()?->getLocalizedFullTitle($locale);
        $formatted = Carbon::parse($deadline)->locale(substr($locale, 0, 2))->isoFormat('LL');
        $event = $kind === ReminderSchedule::OVERDUE ? EmailLogRepository::EVENT_OVERDUE : EmailLogRepository::EVENT_REMINDER;
        $mailer = new Mailer((int) $context->getId());

        $sent = 0;
        foreach ((new ChapterUserRepository())->getForChapter($row->chapterId) as $chapterUser) {
            $author = Repo::author()->get($chapterUser->authorId);
            $email = $author ? trim((string) $author->getEmail()) : '';
            $invitedAt = $email === '' ? null : $this->log->firstSent(EmailLogRepository::EVENT_INVITATION, $row->chapterId, $email);
            if ($invitedAt === null || !ReminderSchedule::invitedLongEnough($invitedAt, $today)) {
                continue;
            }
            $class = $kind === ReminderSchedule::OVERDUE ? ChapterOverdueReminder::class : ChapterReminder::class;
            $mailable = new $class(
                $context,
                (string) $author->getFullName($locale),
                $row->title,
                $formatted,
                $this->chapterUrl($context, $chapterUser),
                $bookTitle
            );
            try {
                $mailer->sendAutomaticReminder($mailable, [$author], $event, $proposal->submissionId, $row->chapterId, $locale);
            } catch (\Throwable $e) {
                // For example a malformed address: the other authors still get theirs.
                error_log("Chapter reminder to {$email} (chapter {$row->chapterId}) failed: " . $e->getMessage());
                continue;
            }
            $sent++;
        }

        if ($sent > 0) {
            $kind === ReminderSchedule::OVERDUE
                ? $this->states->registerOverdue($row->state)
                : $this->states->markReminderSent($row->state);
        }

        return $sent;
    }

    protected function chapterUrl(Context $context, ChapterUser $chapterUser): string
    {
        // Not from the request: see ConfiguredUrl.
        return ConfiguredUrl::forPress($context->getPath(), [OmpCollectionManagerPlugin::PAGE, 'chapter', $chapterUser->linkKey]);
    }

    protected function pluginEnabled(int $contextId): bool
    {
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');

        return (bool) $settings->getSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, 'enabled');
    }
}
