<?php

/**
 * @file pages/ChapterAdminHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterAdminHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief One chapter of a volume for its editors: authors, deadline,
 *        one-click links, history, and an individual invitation to each
 *        author that the editor writes, sends, and can send again.
 *
 * Access is the chapters board's (VolumeHandler::proposalFor): the volume
 * editors of the book and press managers.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRecordRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterDeadline;
use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\ChapterHistory;
use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\EmailKind;
use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\InvitationText;
use APP\plugins\generic\ompCollectionManager\classes\EmailLogRepository;
use APP\plugins\generic\ompCollectionManager\classes\Mailer;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\ProposalRepository;
use APP\plugins\generic\ompCollectionManager\classes\ReminderSchedule;
use APP\plugins\generic\ompCollectionManager\classes\task\ChapterRemindersTask;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterMessage;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\core\PKPString;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\mail\Mailable;

class ChapterAdminHandler extends VolumeHandler
{
    public const OP_PAGE = 'chapterAdmin';
    public const OP_SEND = 'chapterAdminSend';
    public const OP_DEADLINE = 'chapterAdminDeadline';
    public const OP_NOTE = 'invitationNote';
    public const OP_RECORD = 'chapterAdminRecord';
    public const OP_REMINDERS = 'chapterAdminReminders';
    public const OPS = [self::OP_PAGE, self::OP_SEND, self::OP_DEADLINE, self::OP_NOTE, self::OP_RECORD, self::OP_REMINDERS];

    /** Longest shared note, in characters. */
    public const NOTE_MAX = 5000;

    public static function noteSettingName(int $proposalId): string
    {
        return 'invitationNote.' . $proposalId;
    }

    public function chapterAdmin($args, $request)
    {
        $found = $this->chapterContext($request, (int) ($args[0] ?? 0));
        if (!$found) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        /** @var Proposal $proposal */
        ['proposal' => $proposal, 'row' => $row, 'rows' => $rows] = $found;
        $context = $request->getContext();

        $index = array_search($row, $rows, true);
        $neighbour = fn (int $i) => isset($rows[$i])
            ? ['url' => $this->pageUrl($request, $rows[$i]->chapterId), 'label' => $rows[$i]->number . '. ' . $rows[$i]->title]
            : null;

        $deadline = $this->deadlineOf($row, $proposal);
        $authors = $this->authors($request, $row, $proposal, $deadline, (string) $request->getUserVar('kind'));
        $authorNames = array_column($authors, 'name', 'chapterUserId');

        $history = ChapterHistory::build(
            (new EmailLogRepository())->getForChapter($row->chapterId),
            (new ChapterUserRepository())->getForChapter($row->chapterId),
            $row->state?->declinedAt,
            $row->state?->cancelledAt,
            (new ChapterRecordRepository())->getForChapter($row->chapterId)
        );
        $senders = [];
        foreach ($history as &$entry) {
            $entry['label'] = __('plugins.generic.ompCollectionManager.chapterAdmin.history.' . $entry['event']);
            if ($entry['event'] === 'record') {
                // Stored sanitized; sanitized again before it is printed raw.
                $entry['body'] = PKPString::stripUnsafeHtml((string) $entry['body']);
                $entry['who'] = $entry['chapterUserId'] ? (string) ($authorNames[$entry['chapterUserId']] ?? '') : '';
                $entry['time'] = $entry['date'] ? substr($entry['date'], 11, 5) : '';
            }
            $entry['date'] = $entry['date'] ? $this->formatDate(substr($entry['date'], 0, 10)) : null;
            if ($entry['sentBy']) {
                $senders[$entry['sentBy']] ??= (string) Repo::user()->get($entry['sentBy'])?->getFullName();
            }
            $entry['sender'] = $entry['sentBy'] ? $senders[$entry['sentBy']] : '';
        }
        unset($entry);

        $chapterSubmission = $row->chapterSubmissionId ? Repo::submission()->get($row->chapterSubmissionId) : null;
        $card = $this->card($request, $row);

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'bookTitle' => Repo::submission()->get($proposal->submissionId)?->getCurrentPublication()->getLocalizedFullTitle(),
            'boardUrl' => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumeHandler::OP_BOARD, [$proposal->submissionId]),
            'chapterId' => $row->chapterId,
            'number' => $row->number,
            'chapterTitle' => $row->title,
            'statusLabel' => $card['label'],
            'statusTone' => $card['tone'],
            'previous' => $index === false ? null : $neighbour($index - 1),
            'next' => $index === false ? null : $neighbour($index + 1),
            'authors' => $authors,
            'deadline' => $deadline ? $this->formatDate($deadline) : null,
            'deadlineValue' => $row->state?->deadline ?: '',
            'deadlineOwn' => ChapterDeadline::isOwn($row->state?->deadline, $proposal->deadlineDefault),
            'volumeDeadline' => $proposal->deadlineDefault ? $this->formatDate($proposal->deadlineDefault) : null,
            'history' => $history,
            'workflowUrl' => $chapterSubmission
                ? Repo::submission()->getWorkflowUrlByUserRoles($chapterSubmission, (int) $request->getUser()->getId())
                : null,
            'sent' => $this->sentName($authors, (int) $request->getUserVar('sentTo')),
            'suppressed' => (bool) $request->getUserVar('suppressed'),
            'sentKind' => str_ends_with((string) $request->getUserVar('kind'), ':' . EmailKind::MESSAGE) ? EmailKind::MESSAGE : EmailKind::INVITATION,
            'saved' => (string) $request->getUserVar('saved'),
            'error' => preg_replace('/\W/', '', (string) $request->getUserVar('error')),
            'now' => date('Y-m-d\TH:i'),
            // The author whose email box is shown: the one just switched or written to.
            'selectedAuthor' => (int) explode(':', (string) $request->getUserVar('kind'))[0] ?: (int) $request->getUserVar('sentTo'),
            'pressName' => $context->getLocalizedName(),
            'reminders' => $this->reminderStatus($row, $deadline),
        ]);

        return $this->show($request, 'chapterAdmin.tpl', $row->number . '. ' . $row->title);
    }

    public function chapterAdminDeadline($args, $request)
    {
        $chapterId = (int) $request->getUserVar('chapterId');
        if (!$request->isPost() || !$request->checkCSRF() || !($found = $this->chapterContext($request, $chapterId))) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        $value = trim((string) $request->getUserVar('deadline'));
        $date = $value === '' ? null : \DateTime::createFromFormat('!Y-m-d', $value);
        if ($value !== '' && (!$date || $date->format('Y-m-d') !== $value)) {
            return $request->redirectUrl($this->pageUrl($request, $chapterId, ['error' => 'deadline']));
        }

        $states = new ChapterStateRepository();
        $state = $found['row']->state ?? $states->create($chapterId);
        // Following the volume stores the volume's date, as DeadlineMover does:
        // reminders and the board read the chapter's own column.
        $newDeadline = $value === '' ? $found['proposal']->deadlineDefault : $value;
        if ($newDeadline !== $state->deadline) {
            // The reminders belong to the old date; the new one gets its own.
            $state->resetReminders();
        }
        $state->deadline = $newDeadline;
        $states->save($state);

        return $request->redirectUrl($this->pageUrl($request, $chapterId, ['saved' => 'deadline']));
    }

    /** Pause or resume the chapter's deadline reminders. */
    public function chapterAdminReminders($args, $request)
    {
        $chapterId = (int) $request->getUserVar('chapterId');
        if (!$request->isPost() || !$request->checkCSRF() || !($found = $this->chapterContext($request, $chapterId))) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        $states = new ChapterStateRepository();
        $state = $found['row']->state ?? $states->create($chapterId);
        $paused = (bool) $request->getUserVar('paused');
        $states->pauseReminders($state, $paused);

        return $request->redirectUrl($this->pageUrl($request, $chapterId, ['saved' => $paused ? 'remindersPaused' : 'remindersResumed']));
    }

    /**
     * What the reminders will do next, for the line under the deadline;
     * null when the chapter no longer waits for a first version.
     *
     * @return array{paused: bool, text: string}|null
     */
    protected function reminderStatus(ChapterRow $row, ?string $deadline): ?array
    {
        $state = $row->state;
        if (!in_array($state?->contribution ?? ChapterState::INVITED, ChapterState::beforeDelivery(), true)) {
            return null;
        }
        $key = 'plugins.generic.ompCollectionManager.chapterAdmin.reminders.';
        if ($state?->remindersPaused) {
            return ['paused' => true, 'text' => __($key . 'paused')];
        }
        if (!$deadline) {
            return ['paused' => false, 'text' => __($key . 'noDeadline')];
        }
        $log = new EmailLogRepository();
        $invitedAts = [];
        foreach ((new ChapterUserRepository())->getForChapter($row->chapterId) as $chapterUser) {
            $email = trim((string) Repo::author()->get($chapterUser->authorId)?->getEmail());
            $invitedAt = $email === '' ? null : $log->firstSent(EmailLogRepository::EVENT_INVITATION, $row->chapterId, $email);
            if ($invitedAt !== null) {
                $invitedAts[] = $invitedAt;
            }
        }
        $eligibleFrom = ReminderSchedule::firstEligibleDay($invitedAts);
        if ($eligibleFrom === null) {
            return ['paused' => false, 'text' => __($key . 'notInvited')];
        }
        $today = date('Y-m-d');
        $next = ReminderSchedule::next($state ?? new ChapterState(), $deadline, $today);
        if (!$next) {
            return ['paused' => false, 'text' => __($key . 'done')];
        }
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');
        $ranToday = $settings->getSetting(\APP\core\Application::SITE_CONTEXT_ID, OcmSchemaMigration::PLUGIN_NAME, ChapterRemindersTask::SETTING_LAST_RUN) === $today;
        // Today's run is over: what is due now goes out with tomorrow's.
        $date = $next['date'] <= $today && $ranToday ? date('Y-m-d', strtotime($today . ' +1 day')) : max($next['date'], $today);
        // No author is reminded in the first week after their invitation.
        $date = max($date, $eligibleFrom);

        return ['paused' => false, 'text' => __($key . 'next.' . $next['kind'], ['date' => $this->formatDate($date)])];
    }

    /**
     * Send the invitation or message the editor wrote to one author of the
     * chapter, and add it to the chapter's record.
     */
    public function chapterAdminSend($args, $request)
    {
        $chapterId = (int) $request->getUserVar('chapterId');
        if (!$request->isPost() || !$request->checkCSRF() || !($found = $this->chapterContext($request, $chapterId))) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        /** @var Proposal $proposal */
        ['proposal' => $proposal, 'row' => $row, 'rows' => $rows] = $found;
        $fail = fn (string $error) => $request->redirectUrl($this->pageUrl($request, $chapterId, ['error' => $error]));

        $chapterUserId = (int) $request->getUserVar('chapterUserId');
        $chapterUser = null;
        foreach ((new ChapterUserRepository())->getForChapter($chapterId) as $candidate) {
            if ($candidate->id === $chapterUserId) {
                $chapterUser = $candidate;
            }
        }
        if (!$chapterUser) {
            return $fail('recipient');
        }
        $kind = $request->getUserVar('kind') === EmailKind::MESSAGE ? EmailKind::MESSAGE : EmailKind::INVITATION;
        // A refused email comes back to the same author's box of the same kind.
        $fail = fn (string $error) => $request->redirectUrl($this->pageUrl($request, $chapterId, ['error' => $error, 'kind' => $chapterUser->id . ':' . $kind]));
        $author = Repo::author()->get($chapterUser->authorId);
        $email = $author ? trim((string) $author->getEmail()) : '';
        $deadline = $this->deadlineOf($row, $proposal);
        if ($reason = $this->blockedReason($row, $email, $deadline, $kind)) {
            return $fail($reason);
        }
        $subject = trim(str_replace(["\r", "\n"], ' ', (string) $request->getUserVar('subject')));
        $html = PKPString::stripUnsafeHtml(InvitationText::blocksToParagraphs((string) $request->getUserVar('body')));
        if ($subject === '' || trim(strip_tags($html)) === '') {
            return $fail('empty');
        }
        if ($kind === EmailKind::INVITATION && !InvitationText::hasLink($html, $chapterUser->linkKey)) {
            return $fail('linkMissing');
        }
        $context = $request->getContext();
        $mailable = $this->mailable($request, $chapterUser, (string) $author->getFullName(), $row->title, $deadline, $kind);
        if (!Repo::emailTemplate()->getByKey((int) $context->getId(), $mailable::getEmailTemplateKey())) {
            return $fail('noTemplate');
        }

        $subject = mb_substr($subject, 0, 255);
        $userId = (int) $request->getUser()->getId();
        $mailer = new Mailer((int) $context->getId(), $userId);
        $mailer->sendEditorApproved(
            $mailable,
            [$author],
            $kind === EmailKind::MESSAGE ? EmailLogRepository::EVENT_MESSAGE : EmailLogRepository::EVENT_INVITATION,
            $proposal->submissionId,
            $chapterId,
            $subject,
            $html,
            true
        );
        // Written after sending: if sending fails with an error, there is no
        // entry claiming it went out.
        $suppressed = Mailer::emailsSuppressed((int) $context->getId());
        (new ChapterRecordRepository())->add(
            $chapterId,
            $chapterUser->id,
            $kind === EmailKind::MESSAGE ? ChapterRecordRepository::SOURCE_MESSAGE : ChapterRecordRepository::SOURCE_INVITATION,
            __('plugins.generic.ompCollectionManager.chapterAdmin.record.sentTitle.' . $kind, ['subject' => $subject]),
            Core::getCurrentDate(),
            $html,
            $userId,
            $mailer->lastLogId(),
            $suppressed ? ChapterRecordRepository::DELIVERY_SUPPRESSED : ChapterRecordRepository::DELIVERY_SENT
        );

        $params = ['sentTo' => $chapterUser->id];
        if ($suppressed) {
            $params['suppressed'] = 1;
        }
        $target = $chapterId;
        if ($kind === EmailKind::INVITATION && $request->getUserVar('next') && $this->allInvited($chapterId)) {
            $index = array_search($row, $rows, true);
            $target = $index !== false && isset($rows[$index + 1]) ? $rows[$index + 1]->chapterId : $chapterId;
        }

        if ($target === $chapterId) {
            $params['kind'] = $chapterUser->id . ':' . $kind;
        }

        return $request->redirectUrl($this->pageUrl($request, $target, $params));
    }

    /**
     * Add an email or note, pasted by the editor, to the chapter's record.
     */
    public function chapterAdminRecord($args, $request)
    {
        $chapterId = (int) $request->getUserVar('chapterId');
        if (!$request->isPost() || !$request->checkCSRF() || !$this->chapterContext($request, $chapterId)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        $fail = fn (string $error) => $request->redirectUrl($this->pageUrl($request, $chapterId, ['error' => $error]));

        $title = trim(str_replace(["\r", "\n"], ' ', (string) $request->getUserVar('title')));
        if ($title === '') {
            return $fail('recordTitle');
        }
        $value = (string) $request->getUserVar('dateEvent');
        $date = \DateTime::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
            return $fail('recordDate');
        }
        $html = PKPString::stripUnsafeHtml(InvitationText::blocksToParagraphs((string) $request->getUserVar('body')));
        if (trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
            return $fail('recordEmpty');
        }
        $chapterUserId = null;
        foreach ((new ChapterUserRepository())->getForChapter($chapterId) as $candidate) {
            if ($candidate->id === (int) $request->getUserVar('chapterUserId')) {
                $chapterUserId = $candidate->id;
            }
        }

        (new ChapterRecordRepository())->add(
            $chapterId,
            $chapterUserId,
            ChapterRecordRepository::SOURCE_MANUAL,
            $title,
            $date->format('Y-m-d H:i:00'),
            $html,
            (int) $request->getUser()->getId()
        );

        return $request->redirectUrl($this->pageUrl($request, $chapterId, ['saved' => 'record']));
    }

    /**
     * Save the volume's shared note, which starts every invitation's text.
     */
    public function invitationNote($args, $request)
    {
        $proposal = (new ProposalRepository())->getById((int) $request->getUserVar('proposalId'));
        if (!$request->isPost() || !$request->checkCSRF() || !$proposal || !$this->proposalFor($request, $proposal->submissionId)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        $note = trim(str_replace("\r\n", "\n", (string) $request->getUserVar('note')));
        $contextId = (int) $request->getContext()->getId();
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');
        if ($note === '') {
            $settings->deleteSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, self::noteSettingName($proposal->id));
        } else {
            $settings->updateSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, self::noteSettingName($proposal->id), mb_substr($note, 0, self::NOTE_MAX), 'string');
        }

        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, VolumeHandler::OP_BOARD, [$proposal->submissionId], ['noteSaved' => 1]);
    }

    /**
     * The chapter, its volume and all the volume's chapters, if the user may
     * manage the volume.
     *
     * @return ?array{proposal: Proposal, row: ChapterRow, rows: ChapterRow[]}
     */
    protected function chapterContext($request, int $chapterId): ?array
    {
        if (!$chapterId) {
            return null;
        }
        $proposalId = DB::table('ocm_proposed_chapters')->where('chapter_id', $chapterId)->value('proposal_id');
        $proposal = $proposalId ? (new ProposalRepository())->getById((int) $proposalId) : null;
        if (!$proposal || !$this->proposalFor($request, $proposal->submissionId)) {
            return null;
        }
        $rows = (new VolumeOverview())->chapters($proposal);
        foreach ($rows as $row) {
            if ($row->chapterId === $chapterId) {
                return ['proposal' => $proposal, 'row' => $row, 'rows' => $rows];
            }
        }

        return null;
    }

    protected function pageUrl($request, int $chapterId, array $params = []): string
    {
        return $request->url(null, OmpCollectionManagerPlugin::PAGE, self::OP_PAGE, [$chapterId], $params);
    }

    /** The deadline that applies to the chapter (Y-m-d), or null. */
    protected function deadlineOf(ChapterRow $row, Proposal $proposal): ?string
    {
        return ChapterDeadline::effective($row->state?->deadline, $proposal->deadlineDefault);
    }

    protected function formatDate(string $ymd): string
    {
        return Carbon::parse($ymd)->locale(substr(Locale::getLocale(), 0, 2))->isoFormat('LL');
    }

    protected function note(int $contextId, int $proposalId): string
    {
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');

        return (string) $settings->getSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, self::noteSettingName($proposalId));
    }

    /**
     * Every author of the chapter, with the invitation and the message the
     * editor starts from, and which of the two the page offers.
     *
     * @param string $kindOverride "<chapterUserId>:<kind>" from the switch link
     *
     * @return array<int, array<string,mixed>>
     */
    protected function authors($request, ChapterRow $row, Proposal $proposal, ?string $deadline, string $kindOverride = ''): array
    {
        [$overrideId, $overrideKind] = array_pad(explode(':', $kindOverride, 2), 2, '');
        $context = $request->getContext();
        $note = $this->note((int) $context->getId(), $proposal->id);
        $log = new EmailLogRepository();
        $authors = [];
        foreach ((new ChapterUserRepository())->getForChapter($row->chapterId) as $chapterUser) {
            $author = Repo::author()->get($chapterUser->authorId);
            $email = $author ? trim((string) $author->getEmail()) : '';
            $name = $author ? (string) $author->getFullName() : '';
            $kind = EmailKind::for($chapterUser->isRegistered(), (bool) $row->chapterSubmissionId, (bool) $row->state?->isClosed());
            if ((int) $overrideId === $chapterUser->id && in_array($overrideKind, [EmailKind::INVITATION, EmailKind::MESSAGE], true)) {
                $kind = $overrideKind;
            }
            $compositions = [];
            foreach ([EmailKind::INVITATION, EmailKind::MESSAGE] as $k) {
                $compositions[$k] = $author
                    ? $this->composition($request, $chapterUser, $name, $row->title, $deadline, $k === EmailKind::INVITATION ? $note : '', $k)
                    : ['subject' => '', 'html' => ''];
            }
            $authors[] = [
                'chapterUserId' => $chapterUser->id,
                'linkKey' => $chapterUser->linkKey,
                'name' => $author ? (string) $author->getFullName() : '',
                'email' => $email,
                'registered' => $chapterUser->dateRegistered ? $this->formatDate(substr($chapterUser->dateRegistered, 0, 10)) : null,
                'linkUrl' => $chapterUser->isRegistered() ? null : $this->chapterUrl($request, $chapterUser),
                'invitedBefore' => $email !== '' && $log->wasSent(EmailLogRepository::EVENT_INVITATION, $row->chapterId, $email),
                'kind' => $kind,
                'switchUrl' => $this->pageUrl($request, $row->chapterId, [
                    'kind' => $chapterUser->id . ':' . ($kind === EmailKind::INVITATION ? EmailKind::MESSAGE : EmailKind::INVITATION),
                ]),
                'blocked' => $this->blockedReason($row, $email, $deadline, $kind),
                'subject' => $compositions[$kind]['subject'],
                'html' => $compositions[$kind]['html'],
            ];
        }

        return $authors;
    }

    /**
     * Whether every author of the chapter who has an email address has been
     * sent an invitation. Until then, "then open the next chapter" stays on
     * this chapter, so a co-author is not skipped.
     */
    protected function allInvited(int $chapterId): bool
    {
        $log = new EmailLogRepository();
        foreach ((new ChapterUserRepository())->getForChapter($chapterId) as $chapterUser) {
            $email = trim((string) Repo::author()->get($chapterUser->authorId)?->getEmail());
            if ($email !== '' && !$log->wasSent(EmailLogRepository::EVENT_INVITATION, $chapterId, $email)) {
                return false;
            }
        }

        return true;
    }

    /** The name of the author an invitation was just sent to, for the notice. */
    protected function sentName(array $authors, int $chapterUserId): string
    {
        foreach ($authors as $author) {
            if ($author['chapterUserId'] === $chapterUserId) {
                return $author['name'];
            }
        }

        return '';
    }

    /** Why an invitation can't be sent now, as a locale key suffix, or null. */
    protected function blockedReason(ChapterRow $row, string $email, ?string $deadline, string $kind = EmailKind::INVITATION): ?string
    {
        if ($kind === EmailKind::MESSAGE) {
            return $email === '' ? 'noEmail' : null;
        }

        return match (true) {
            (bool) $row->state?->isClosed() => 'closed',
            $email === '' => 'noEmail',
            $deadline === null => 'noDeadline',
            default => null,
        };
    }

    protected function chapterUrl($request, ChapterUser $chapterUser): string
    {
        return $request->url($request->getContext()->getPath(), OmpCollectionManagerPlugin::PAGE, 'chapter', [$chapterUser->linkKey]);
    }

    protected function mailable($request, ChapterUser $chapterUser, string $authorName, string $chapterTitle, ?string $deadline, string $kind = EmailKind::INVITATION): Mailable
    {
        $context = $request->getContext();
        if ($kind === EmailKind::MESSAGE) {
            return new ChapterMessage($context, $authorName, $chapterTitle, $this->chapterUrl($request, $chapterUser));
        }

        return new ChapterInvitation(
            $context,
            $authorName,
            $chapterTitle,
            $deadline ? $this->formatDate($deadline) : '',
            $this->chapterUrl($request, $chapterUser),
            $request->url($context->getPath(), OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_ABOUT, [$chapterUser->linkKey])
        );
    }

    /**
     * The press template filled in for one author: the subject as plain text
     * and the body as sanitized HTML for the formatted text box, with the
     * volume's shared note after the salutation (invitations only).
     *
     * @return array{subject: string, html: string}
     */
    protected function composition($request, ChapterUser $chapterUser, string $authorName, string $chapterTitle, ?string $deadline, string $note, string $kind): array
    {
        $mailable = $this->mailable($request, $chapterUser, $authorName, $chapterTitle, $deadline, $kind);
        $template = Repo::emailTemplate()->getByKey((int) $request->getContext()->getId(), $mailable::getEmailTemplateKey());
        if (!$template) {
            return ['subject' => '', 'html' => ''];
        }
        // Signed by the editor who writes: {$signature} is their profile
        // signature, or their name.
        $mailable->sender($request->getUser());
        $mailable->setData(Locale::getLocale());
        $vars = $mailable->viewData;

        return [
            'subject' => InvitationText::toPlainText(InvitationText::fill((string) $template->getLocalizedData('subject'), $vars)),
            'html' => InvitationText::insertNoteHtml(
                PKPString::stripUnsafeHtml(InvitationText::linkify(InvitationText::fill((string) $template->getLocalizedData('body'), $vars))),
                $note
            ),
        ];
    }
}
