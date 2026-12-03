<?php

/**
 * @file pages/ChapterHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Chapter author's page, reached through the one-click invitation link:
 *        account setup on first open, login for returning authors, then the
 *        chapter's progress, shared reviews and uploads. Uploading the first
 *        version creates the chapter submission; revisions go into the
 *        current review round of that submission.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\core\Application;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\ChapterReviewStatus;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterSubmissionSpawner;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\db\DAORegistry;
use PKP\security\authorization\ContextRequiredPolicy;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\submission\reviewRound\ReviewRound;
use PKP\submission\SubmissionComment;
use PKP\submissionFile\SubmissionFile;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;

class ChapterHandler extends Handler
{
    /** @deprecated use OmpCollectionManagerPlugin::PAGE */
    public const PAGE = OmpCollectionManagerPlugin::PAGE;

    public const OP_CHAPTER = 'chapter';
    public const OP_UPLOAD = 'chapterUpload';
    public const OP_RESPOND = 'chapterRespond';

    /** Ops an invited author without an account reaches through the link. */
    public const LOGIN_EXEMPT_OPS = [self::OP_CHAPTER, self::OP_RESPOND];

    /** Extensions accepted for chapter uploads. */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'tex', 'md', 'zip'];

    public OmpCollectionManagerPlugin $plugin;

    public function __construct(OmpCollectionManagerPlugin $plugin)
    {
        parent::__construct();
        $this->plugin = $plugin;
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        $request->redirect(null, 'index');
    }

    public function chapter($args, $request)
    {
        $key = (string) ($args[0] ?? '');
        $chapterUsers = new ChapterUserRepository();
        $chapterUser = $chapterUsers->getByLinkKey($key);
        $row = $chapterUser ? (new VolumeOverview())->forChapter($chapterUser->chapterId) : null;
        if (!$chapterUser || !$row) {
            return $this->message($request, 'chapter.link.invalid');
        }

        $chapterUsers->markOpened($chapterUser);
        $states = new ChapterStateRepository();
        if ($row->state && $row->contribution() === ChapterState::INVITED) {
            $states->setContribution($row->state, ChapterState::OPENED);
        }
        $user = $request->getUser();

        if ($user && (int) $user->getId() === (int) $chapterUser->userId) {
            // The author is here and working on it.
            if ($row->state && in_array($row->contribution(), [ChapterState::INVITED, ChapterState::OPENED, ChapterState::COMMITTED], true)) {
                $states->setContribution($row->state, ChapterState::WRITING);
            }

            return $this->showChapter($request, $key, (new VolumeOverview())->forChapter($chapterUser->chapterId));
        }

        if ($chapterUser->isRegistered()) {
            return $this->display($request, 'chapterMessage.tpl', [
                'message' => __('plugins.generic.ompCollectionManager.chapter.loginRequired'),
                'loginUrl' => $request->url(null, 'login', null, null, [
                    'source' => $request->getRequestUrl(),
                ]),
            ]);
        }

        if ($user) {
            if ($this->matchesAuthorEmail($chapterUser, $user->getEmail())) {
                $chapterUsers->attachUser($chapterUser, (int) $user->getId());
                $this->commit($row);

                return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_CHAPTER, [$key]);
            }

            return $this->message($request, 'chapter.wrongUser');
        }

        if ($row->isSettled()) {
            return $this->message($request, 'chapter.closed');
        }

        if ($request->isPost()) {
            return $this->setupAccount($request, $chapterUser, $row, $key);
        }

        return $this->display($request, 'setupAccount.tpl', $this->setupVars($request, $row, $key));
    }

    /**
     * Upload of the first version (creates the chapter submission) or of a
     * revision (goes into the current review round).
     */
    public function chapterUpload($args, $request)
    {
        $key = (string) ($args[0] ?? '');
        [$chapterUser, $row] = $this->authorContext($request, $key);
        if (!$chapterUser || !$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'chapter.error');
        }

        $upload = $_FILES['chapterFile'] ?? null;
        $name = $upload ? basename((string) $upload['name']) : '';
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            return $this->showChapter($request, $key, $row, __('plugins.generic.ompCollectionManager.chapter.upload.missing'));
        }
        if (!in_array($extension, self::EXTENSIONS, true)) {
            return $this->showChapter($request, $key, $row, __('plugins.generic.ompCollectionManager.chapter.upload.type', ['types' => implode(', ', self::EXTENSIONS)]));
        }

        if ($this->canUploadFirstVersion($row)) {
            (new ChapterSubmissionSpawner())->spawn($chapterUser, $upload['tmp_name'], $name, (int) $request->getUser()->getId());
        } elseif ($this->canUploadRevision($row)) {
            $this->addRevision($request, $row, $upload['tmp_name'], $name);
        } else {
            return $this->message($request, 'chapter.error');
        }

        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_CHAPTER, [$key], ['uploaded' => 1]);
    }

    /**
     * Decline the invitation, or withdraw after committing (decision 6).
     * Declining also works from the account setup page, before an account exists.
     */
    public function chapterRespond($args, $request)
    {
        $key = (string) ($args[0] ?? '');
        if (!$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'chapter.error');
        }
        $chapterUser = (new ChapterUserRepository())->getByLinkKey($key);
        $row = $chapterUser ? (new VolumeOverview())->forChapter($chapterUser->chapterId) : null;
        if (!$chapterUser || !$row || !$row->state || $row->isSettled()) {
            return $this->message($request, 'chapter.error');
        }
        $user = $request->getUser();
        $isAuthor = $user && (int) $user->getId() === (int) $chapterUser->userId;
        $action = (string) $request->getUserVar('response');

        $states = new ChapterStateRepository();
        if ($action === 'decline' && !$row->chapterSubmissionId && ($isAuthor || !$chapterUser->isRegistered())) {
            $states->setContribution($row->state, ChapterState::DECLINED);
        } elseif ($action === 'withdraw' && $isAuthor) {
            $states->setContribution($row->state, ChapterState::WITHDRAWN);
        } else {
            return $this->message($request, 'chapter.error');
        }

        return $this->message($request, 'chapter.response.' . $action);
    }

    // ------------------------------------------------------------------

    protected function showChapter($request, string $key, ChapterRow $row, ?string $error = null)
    {
        $chapterSubmission = $row->chapterSubmissionId ? Repo::submission()->get($row->chapterSubmissionId) : null;
        $context = $request->getContext();
        $book = $this->bookFor($row);

        $task = $this->taskKey($row);
        $vars = [
            'chapterKey' => $key,
            'chapterTitle' => $row->title,
            'chapterNumber' => $row->number,
            'bookTitle' => $book?->getCurrentPublication()->getLocalizedFullTitle() ?? '',
            'deadline' => $row->state?->deadline,
            'daysLeft' => $row->daysLeft(),
            'overdue' => $row->isOverdue(),
            'steps' => array_map(fn ($step, $i) => [
                'label' => __('plugins.generic.ompCollectionManager.chapter.step.' . $step),
                'state' => $i < $row->step() ? 'done' : ($i === $row->step() ? 'current' : 'todo'),
            ], ChapterRow::STEPS, array_keys(ChapterRow::STEPS)),
            'statusLabel' => __('plugins.generic.ompCollectionManager.status.' . $row->labelKey(), [
                'round' => $row->review->round,
                'stage' => $row->review->stageKey() ? __('plugins.generic.ompCollectionManager.stage.' . $row->review->stageKey()) : '',
            ]),
            'taskTitle' => __('plugins.generic.ompCollectionManager.chapter.task.' . $task . '.title', [
                'deadline' => $row->state?->deadline ?? '',
            ]),
            'taskText' => __('plugins.generic.ompCollectionManager.chapter.task.' . $task . '.text', [
                'round' => $row->review->round,
            ]),
            'canUpload' => $this->canUploadFirstVersion($row) || $this->canUploadRevision($row),
            'uploadLabel' => __('plugins.generic.ompCollectionManager.chapter.upload.' . ($this->canUploadRevision($row) ? 'revision' : 'first')),
            'accept' => '.' . implode(',.', ChapterHandler::EXTENSIONS),
            'canDecline' => !$row->chapterSubmissionId && !$row->isSettled(),
            'canWithdraw' => !$row->isSettled(),
            'reviews' => $chapterSubmission ? $this->sharedReviews($row) : [],
            'files' => $chapterSubmission ? $this->files($row->chapterSubmissionId) : [],
            'workflowUrl' => $chapterSubmission
                ? Repo::submission()->getWorkflowUrlByUserRoles($chapterSubmission, (int) $request->getUser()->getId())
                : null,
            'uploaded' => (bool) $request->getUserVar('uploaded'),
            'error' => $error,
            'pressName' => $context->getLocalizedName(),
            'volumePageUrl' => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_ABOUT, [$key]),
        ];

        return $this->display($request, 'chapter.tpl', $vars);
    }

    protected function taskKey(ChapterRow $row): string
    {
        if ($row->column() === ChapterRow::COLUMN_CLOSED) {
            return $row->review->status === ChapterReviewStatus::DECLINED ? 'declined' : $row->contribution();
        }

        return match ($row->review->status) {
            ChapterReviewStatus::NONE => 'write',
            ChapterReviewStatus::AWAITING_EDITOR => 'delivered',
            ChapterReviewStatus::REVISIONS_REQUESTED, ChapterReviewStatus::RESUBMIT => 'revise',
            ChapterReviewStatus::REVISIONS_SUBMITTED, ChapterReviewStatus::RESUBMIT_SUBMITTED => 'revised',
            ChapterReviewStatus::ACCEPTED => 'accepted',
            default => 'review',
        };
    }

    protected function canUploadFirstVersion(ChapterRow $row): bool
    {
        return !$row->chapterSubmissionId
            && in_array($row->contribution(), [ChapterState::OPENED, ChapterState::COMMITTED, ChapterState::WRITING], true);
    }

    protected function canUploadRevision(ChapterRow $row): bool
    {
        return $row->chapterSubmissionId
            && !$row->isSettled()
            && in_array($row->review->status, array_merge(ChapterReviewStatus::AUTHOR_TURN, [
                ChapterReviewStatus::REVISIONS_SUBMITTED,
                ChapterReviewStatus::RESUBMIT_SUBMITTED,
            ]), true);
    }

    protected function addRevision($request, ChapterRow $row, string $path, string $name): void
    {
        $submission = Repo::submission()->get($row->chapterSubmissionId);
        $context = $request->getContext();
        $fileStage = $row->review->stageId === WORKFLOW_STAGE_ID_INTERNAL_REVIEW
            ? SubmissionFile::SUBMISSION_FILE_INTERNAL_REVIEW_REVISION
            : SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION;
        $dir = Repo::submissionFile()->getSubmissionDir($context->getId(), $submission->getId());
        $fileId = app()->get('file')->add($path, $dir . '/' . uniqid() . '.' . pathinfo($name, PATHINFO_EXTENSION));
        $genre = DB::table('genres')->where('context_id', $context->getId())->where('entry_key', 'CHAPTER')->first();

        Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
            'submissionId' => $submission->getId(),
            'fileId' => $fileId,
            'fileStage' => $fileStage,
            'assocType' => Application::ASSOC_TYPE_REVIEW_ROUND,
            'assocId' => $row->review->reviewRoundId,
            'genreId' => $genre?->genre_id,
            'name' => [(string) $submission->getData('locale') => $name],
            'uploaderUserId' => (int) $request->getUser()->getId(),
            'viewable' => false,
        ]));
    }

    /**
     * Reviews of rounds in which the editors have taken a decision. Comments
     * the reviewer marked for the editor only are never shown.
     *
     * @return array<int, array{round: int, stage: string, reviewer: string, comments: string, date: string}>
     */
    protected function sharedReviews(ChapterRow $row): array
    {
        /** @var \PKP\submission\reviewRound\ReviewRoundDAO $roundDao */
        $roundDao = DAORegistry::getDAO('ReviewRoundDAO');
        $rounds = $roundDao->getBySubmissionId($row->chapterSubmissionId)->toArray();
        $sharedStatuses = [
            ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_REQUESTED,
            ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_SUBMITTED,
            ReviewRound::REVIEW_ROUND_STATUS_RESUBMIT_FOR_REVIEW,
            ReviewRound::REVIEW_ROUND_STATUS_RESUBMIT_FOR_REVIEW_SUBMITTED,
            ReviewRound::REVIEW_ROUND_STATUS_SENT_TO_EXTERNAL,
            ReviewRound::REVIEW_ROUND_STATUS_ACCEPTED,
            ReviewRound::REVIEW_ROUND_STATUS_DECLINED,
        ];
        $latest = [];
        foreach ($rounds as $round) {
            $latest[$round->getStageId()] = max($latest[$round->getStageId()] ?? 0, (int) $round->getRound());
        }

        $reviews = [];
        foreach ($rounds as $round) {
            $isShared = in_array((int) $round->getStatus(), $sharedStatuses, true)
                || (int) $round->getRound() < $latest[$round->getStageId()]
                || $round->getStageId() < $row->review->stageId;
            if (!$isShared) {
                continue;
            }
            $letter = 'A';
            $assignments = Repo::reviewAssignment()->getCollector()
                ->filterByReviewRoundIds([$round->getId()])
                ->getMany()
                ->sortBy(fn ($a) => $a->getId());
            foreach ($assignments as $assignment) {
                if (!$assignment->getDateCompleted() || $assignment->getDeclined() || $assignment->getCancelled()) {
                    continue;
                }
                $comments = DB::table('submission_comments')
                    ->where('submission_id', $row->chapterSubmissionId)
                    ->where('assoc_id', $assignment->getId())
                    ->where('comment_type', SubmissionComment::COMMENT_TYPE_PEER_REVIEW)
                    ->where('viewable', 1)
                    ->orderBy('comment_id')
                    ->pluck('comments')
                    ->all();
                if (!$comments) {
                    continue;
                }
                $reviews[] = [
                    'round' => (int) $round->getRound(),
                    'stage' => __('plugins.generic.ompCollectionManager.stage.' . ($round->getStageId() === WORKFLOW_STAGE_ID_INTERNAL_REVIEW ? 'internal' : 'external')),
                    'reviewer' => __('plugins.generic.ompCollectionManager.chapter.reviewer', ['letter' => $letter++]),
                    'comments' => implode("\n", $comments),
                    'date' => substr((string) $assignment->getDateCompleted(), 0, 10),
                ];
            }
        }

        return array_reverse($reviews);
    }

    /** @return array<int, array{name: string, date: string, kind: string}> */
    protected function files(int $chapterSubmissionId): array
    {
        $kinds = [
            SubmissionFile::SUBMISSION_FILE_SUBMISSION => 'first',
            SubmissionFile::SUBMISSION_FILE_INTERNAL_REVIEW_REVISION => 'revision',
            SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION => 'revision',
        ];
        $files = [];
        foreach (Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$chapterSubmissionId])
            ->filterByFileStages(array_keys($kinds))
            ->getMany() as $file) {
            $files[] = [
                'name' => (string) $file->getLocalizedData('name'),
                'date' => substr((string) $file->getData('createdAt'), 0, 10),
                'kind' => __('plugins.generic.ompCollectionManager.chapter.file.' . $kinds[$file->getData('fileStage')]),
            ];
        }
        usort($files, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $files;
    }

    /** @return array{0: ?ChapterUser, 1: ?ChapterRow} */
    protected function authorContext($request, string $key): array
    {
        $chapterUser = (new ChapterUserRepository())->getByLinkKey($key);
        $user = $request->getUser();
        if (!$chapterUser || !$user || (int) $user->getId() !== (int) $chapterUser->userId) {
            return [null, null];
        }
        $row = (new VolumeOverview())->forChapter($chapterUser->chapterId);

        return $row ? [$chapterUser, $row] : [null, null];
    }

    protected function bookFor(ChapterRow $row)
    {
        $chapter = DAORegistry::getDAO('ChapterDAO')->getChapter($row->chapterId);
        $publication = $chapter ? Repo::publication()->get((int) $chapter->getData('publicationId')) : null;

        return $publication ? Repo::submission()->get((int) $publication->getData('submissionId')) : null;
    }

    protected function commit(ChapterRow $row): void
    {
        if ($row->state && in_array($row->contribution(), [ChapterState::INVITED, ChapterState::OPENED], true)) {
            (new ChapterStateRepository())->setContribution($row->state, ChapterState::COMMITTED);
        }
    }

    protected function setupVars($request, ChapterRow $row, string $key, ?string $error = null): array
    {
        $book = $this->bookFor($row);

        return [
            'chapterKey' => $key,
            'chapterTitle' => $row->title,
            'bookTitle' => $book?->getCurrentPublication()->getLocalizedFullTitle() ?? '',
            'deadline' => $row->state?->deadline,
            'error' => $error,
            'volumePageUrl' => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_ABOUT, [$key]),
        ];
    }

    protected function setupAccount($request, ChapterUser $chapterUser, ChapterRow $row, string $key)
    {
        if (!$request->checkCSRF()) {
            return $this->message($request, 'chapter.error');
        }

        $username = trim((string) $request->getUserVar('username'));
        $password = (string) $request->getUserVar('password');
        $givenName = trim((string) $request->getUserVar('givenName'));
        $familyName = trim((string) $request->getUserVar('familyName'));

        if ($username === '' || $password === '' || $givenName === '' || $familyName === '') {
            return $this->display($request, 'setupAccount.tpl', $this->setupVars($request, $row, $key, __('plugins.generic.ompCollectionManager.chapter.setup.incomplete')));
        }

        $author = Repo::author()->get($chapterUser->authorId);

        if ($author && $author->getEmail() && Repo::user()->getByEmail($author->getEmail(), true)) {
            return $this->display($request, 'chapterMessage.tpl', [
                'message' => __('plugins.generic.ompCollectionManager.chapter.existingAccount'),
                'loginUrl' => $request->url(null, 'login', null, null, [
                    'source' => $request->getRequestUrl(),
                ]),
            ]);
        }

        if (Repo::user()->getByUsername($username, true)) {
            return $this->display($request, 'setupAccount.tpl', $this->setupVars($request, $row, $key, __('plugins.generic.ompCollectionManager.chapter.setup.usernameTaken')));
        }

        $user = Repo::user()->newDataObject();
        $user->setUsername($username);
        $user->setEmail($author ? $author->getEmail() : '');
        $user->setPassword(Validation::encryptCredentials($username, $password));
        $user->setGivenName($givenName, $request->getContext()->getPrimaryLocale());
        $user->setFamilyName($familyName, $request->getContext()->getPrimaryLocale());
        $user->setDateRegistered(\PKP\core\Core::getCurrentDate());
        $user->setDateValidated(\PKP\core\Core::getCurrentDate());
        $user->setMustChangePassword(false);
        $userId = Repo::user()->add($user);

        $group = UserGroup::withContextIds([$request->getContext()->getId()])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->orderById()
            ->first();
        if ($group) {
            UserUserGroup::create([
                'userId' => $userId,
                'userGroupId' => $group->userGroupId,
                'dateStart' => null,
                'dateEnd' => null,
                'masthead' => null,
            ]);
        }

        (new ChapterUserRepository())->attachUser($chapterUser, $userId);
        $this->commit($row);

        $reason = null;
        Validation::login($username, $password, $reason);

        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_CHAPTER, [$key]);
    }

    protected function matchesAuthorEmail(ChapterUser $chapterUser, ?string $email): bool
    {
        if (!$email) {
            return false;
        }
        $author = Repo::author()->get($chapterUser->authorId);

        return $author && strcasecmp((string) $author->getEmail(), $email) === 0;
    }

    protected function message($request, string $localeKey)
    {
        return $this->display($request, 'chapterMessage.tpl', [
            'message' => __('plugins.generic.ompCollectionManager.' . $localeKey),
        ]);
    }

    protected function display($request, string $template, array $vars)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(array_merge(['ocmStyles' => $this->plugin->getTemplateResource('ocmStyles.tpl')], $vars));

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }
}
