<?php

/**
 * @file pages/VolumeHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Chapters board of a volume for its editors, and the roll-up of
 *        accepted chapters into the book.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRollUp;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\EmailLogRepository;
use APP\plugins\generic\ompCollectionManager\classes\Phase;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\VolumeEditors;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeAccess;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use APP\template\TemplateManager;
use PKP\db\DAORegistry;
use PKP\security\authorization\ContextRequiredPolicy;

class VolumeHandler extends Handler
{
    public const OP_BOARD = 'volume';
    public const OP_ROLL_UP = 'rollUp';
    public const OPS = [self::OP_BOARD, self::OP_ROLL_UP];

    public function __construct(protected OmpCollectionManagerPlugin $plugin)
    {
        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function volume($args, $request)
    {
        $proposal = $this->proposalFor($request, (int) ($args[0] ?? 0));
        if (!$proposal) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }

        $book = Repo::submission()->get($proposal->submissionId);
        $volumeEditors = new VolumeEditors();
        $isVolumeEditor = $volumeEditors->isVolumeEditor((int) $request->getUser()->getId(), $proposal->submissionId);
        if ($isVolumeEditor) {
            // Keeps chapter assignments in step with the book's contributor list.
            $volumeEditors->sync($proposal->submissionId);
        }
        $overview = new VolumeOverview();
        $rollUp = new ChapterRollUp();
        $log = new EmailLogRepository();

        $columns = [];
        $uninvited = 0;
        foreach ($overview->board($proposal) as $column => $rows) {
            $cards = [];
            foreach ($rows as $row) {
                /** @var ChapterRow $row */
                $cards[] = $this->card($request, $row);
                if ($row->chapterUser
                    && in_array($row->contribution(), [ChapterState::INVITED, ChapterState::OPENED], true)
                    && !$log->getForChapter($row->chapterId)) {
                    $uninvited++;
                }
            }
            $columns[] = [
                'key' => $column,
                'label' => __('plugins.generic.ompCollectionManager.board.column.' . $column),
                'cards' => $cards,
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'bookTitle' => $book->getCurrentPublication()->getLocalizedFullTitle(),
            // Volume editors are authors of the book, not its editors: the
            // editorial view would ask for files they may not read.
            'bookWorkflowUrl' => Repo::submission()->getWorkflowUrlByUserRoles($book, (int) $request->getUser()->getId()),
            'proposalId' => $proposal->id,
            'bookSubmissionId' => $proposal->submissionId,
            'phase' => $proposal->phase,
            'phaseLabel' => __('plugins.generic.ompCollectionManager.phase.' . $proposal->phase),
            'deadlineDefault' => $proposal->deadlineDefault,
            'columns' => $columns,
            'chapterCount' => array_sum(array_map(fn ($c) => count($c['cards']), $columns)),
            'blockerCount' => count($rollUp->blockers($proposal)),
            'canRollUp' => $isVolumeEditor && $rollUp->canRollUp($proposal),
            'uninvitedCount' => $isVolumeEditor && $proposal->phase === Phase::COLLECTION ? $uninvited : 0,
            'isVolumeEditor' => $isVolumeEditor,
            // The shared note that starts every individual invitation.
            'invitationNote' => $proposal->phase === Phase::COLLECTION
                ? (string) DAORegistry::getDAO('PluginSettingsDAO')->getSetting((int) $request->getContext()->getId(), OcmSchemaMigration::PLUGIN_NAME, ChapterAdminHandler::noteSettingName($proposal->id))
                : null,
            'noteSaved' => (bool) $request->getUserVar('noteSaved'),
            'rolledUp' => (int) $request->getUserVar('rolledUp'),
            'isRolledUp' => $proposal->phase === Phase::COMPLETE,
            'volumeTabs' => $this->plugin->getTemplateResource('volumeTabs.tpl'),
            'tabs' => VolumeSettingsHandler::tabs($request, $proposal->submissionId, self::OP_BOARD),
        ]);

        return $this->show($request, 'volume.tpl', (string) $book->getCurrentPublication()->getLocalizedTitle());
    }

    public function rollUp($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        $proposal = $this->proposalFor($request, (int) $request->getUserVar('submissionId'));
        if (!$proposal || !(new VolumeEditors())->isVolumeEditor((int) $request->getUser()->getId(), $proposal->submissionId)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.noAccess');
        }
        $rollUp = new ChapterRollUp();
        if (!$rollUp->canRollUp($proposal)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.volume.rollUp.blocked');
        }
        $copied = $rollUp->rollUp($proposal, (int) $request->getUser()->getId());

        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_BOARD, [$proposal->submissionId], ['rolledUp' => $copied]);
    }

    protected function card($request, ChapterRow $row): array
    {
        $days = $row->daysLeft();
        $dueKey = null;
        if ($days !== null && !$row->isSettled() && ($row->chapterSubmissionId === null || $row->column() === ChapterRow::COLUMN_WRITING)) {
            $dueKey = $days < 0 ? 'overdue' : 'dueIn';
        }

        return [
            'number' => $row->number,
            'title' => $row->title,
            'author' => $row->authorName,
            'column' => $row->column(),
            'label' => __('plugins.generic.ompCollectionManager.status.' . $row->labelKey(), [
                'round' => $row->review->round,
                'stage' => $row->review->stageKey()
                    ? __('plugins.generic.ompCollectionManager.stage.' . $row->review->stageKey())
                    : '',
            ]),
            'tone' => $this->tone($row),
            'due' => $dueKey ? __('plugins.generic.ompCollectionManager.board.' . $dueKey, ['days' => abs($days)]) : null,
            'overdue' => $row->isOverdue(),
            'reviewsAssigned' => $row->review->reviewsAssigned,
            'reviewsCompleted' => $row->review->reviewsCompleted,
            'reviewsAccepted' => $row->review->reviewsAccepted,
            // The chapter page links on to the chapter's workflow once it has one.
            'adminUrl' => $request->url(null, OmpCollectionManagerPlugin::PAGE, ChapterAdminHandler::OP_PAGE, [$row->chapterId]),
            'linkUrl' => $row->chapterUser && !$row->chapterUser->isRegistered() && !$row->isSettled()
                ? $request->url(null, OmpCollectionManagerPlugin::PAGE, 'chapter', [$row->chapterUser->linkKey])
                : null,
            'rolledUp' => (bool) $row->rolledUpFileId,
        ];
    }

    protected function tone(ChapterRow $row): string
    {
        if ($row->isOverdue()) {
            return 'late';
        }

        return match ($row->column()) {
            ChapterRow::COLUMN_ACCEPTED => 'done',
            ChapterRow::COLUMN_CLOSED => 'closed',
            ChapterRow::COLUMN_REVIEW => 'review',
            ChapterRow::COLUMN_WRITING => 'writing',
            default => 'invite',
        };
    }

    /**
     * The proposal of a book in the collection phases, if the current user may
     * see its chapters board: the volume editors, who act on the chapters, and
     * press managers, who only look.
     */
    protected function proposalFor($request, int $bookSubmissionId): ?Proposal
    {
        return VolumeAccess::manageable($request, $bookSubmissionId);
    }

    protected function message($request, string $localeKey)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(['message' => __($localeKey)]);

        return $this->show($request, 'editorMessage.tpl', __('plugins.generic.ompCollectionManager.menu.volumes'));
    }

    /**
     * Show a template inside the dashboard (backend) layout, with its menu.
     */
    protected function show($request, string $template, string $title)
    {
        $this->_isBackendPage = true;
        $this->setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('pageTitle', $title);
        foreach (['editor', 'volume'] as $sheet) {
            $templateMgr->addStyleSheet(
                'ompCollectionManager' . ucfirst($sheet),
                $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/' . $sheet . '.css',
                ['contexts' => 'backend']
            );
        }

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }
}
