<?php

/**
 * @file pages/ProposalHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProposalHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Press-manager page listing proposals and deciding on them.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\EmailLogRepository;
use APP\plugins\generic\ompCollectionManager\classes\Mailer;
use APP\plugins\generic\ompCollectionManager\classes\Phase;
use APP\plugins\generic\ompCollectionManager\classes\ProposalRepository;
use APP\plugins\generic\ompCollectionManager\classes\ProposalWorkflow;
use APP\plugins\generic\ompCollectionManager\classes\VolumeEditors;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\db\DAORegistry;
use PKP\facades\Repo;
use PKP\security\Role;

class ProposalHandler extends Handler
{
    public const OP_INDEX = 'proposals';
    public const OP_ACCEPT = 'accept';
    public const OP_DECLINE = 'decline';
    public const OP_SEND = 'send';
    public const OPS = [self::OP_INDEX, self::OP_ACCEPT, self::OP_DECLINE, self::OP_SEND];

    public function __construct(protected $plugin)
    {
        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new \PKP\security\authorization\ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        return $this->proposals($args, $request);
    }

    public function proposals($args, $request)
    {
        if ($this->isPressManager($request)) {
            return $this->listProposals($request, null);
        }
        // Volume editors see their own volumes, without the book decisions.
        $bookIds = $request->getUser() && $request->getContext()
            ? (new VolumeEditors())->booksOf((int) $request->getUser()->getId(), (int) $request->getContext()->getId())
            : [];
        if (!$bookIds) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.noAccess');
        }

        return $this->listProposals($request, $bookIds);
    }

    public function accept($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        if (!$this->isPressManager($request)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.noAccess');
        }

        $context = $request->getContext();
        $repository = new ProposalRepository();
        $proposal = $repository->getById((int) $request->getUserVar('proposalId'));
        if (!$proposal || !Phase::isUndecided($proposal->phase)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }

        $result = (new ProposalWorkflow())->accept(
            $proposal,
            (int) $request->getUser()->getId(),
            trim((string) $request->getUserVar('decisionNote'))
        );

        $links = [];
        foreach ($result['links'] as $chapterId => $key) {
            $links[] = [
                'chapterId' => $chapterId,
                'url' => $request->url($context->getPath(), OmpCollectionManagerPlugin::PAGE, 'chapter', [$key]),
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'chapterCount' => count($result['chapters']),
            'proposalId' => $proposal->id,
            'links' => $links,
            'pressPath' => $context->getPath(),
        ]);

        return $this->show($request, 'proposalAccepted.tpl', __('plugins.generic.ompCollectionManager.proposals.title'));
    }

    public function decline($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        if (!$this->isPressManager($request)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.noAccess');
        }
        $proposal = (new ProposalRepository())->getById((int) $request->getUserVar('proposalId'));
        if (!$proposal || !Phase::isUndecided($proposal->phase)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        (new ProposalWorkflow())->decline(
            $proposal,
            (int) $request->getUser()->getId(),
            trim((string) $request->getUserVar('decisionNote'))
        );

        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_INDEX);
    }

    /**
     * @param ?int[] $bookIds only these books; null for all (press managers)
     */
    protected function listProposals($request, ?array $bookIds)
    {
        $context = $request->getContext();
        $locale = $context->getPrimaryLocale();

        $rows = DB::table('ocm_proposals as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->leftJoin('publications as pub', 'pub.publication_id', '=', 's.current_publication_id')
            ->leftJoin('publication_settings as ps', function ($join) use ($locale) {
                $join->on('ps.publication_id', '=', 'pub.publication_id')
                    ->where('ps.setting_name', '=', 'title')
                    ->where('ps.locale', '=', $locale);
            })
            ->where('s.context_id', $context->getId())
            ->when($bookIds !== null, fn ($q) => $q->whereIn('p.submission_id', $bookIds))
            ->select('p.proposal_id', 'p.submission_id', 'p.phase', 'p.deadline_default', 'ps.setting_value as title')
            ->orderBy('p.proposal_id')
            ->get();

        $proposals = [];
        foreach ($rows as $row) {
            $proposals[] = [
                'id' => (int) $row->proposal_id,
                'title' => $row->title ?: '#' . $row->submission_id,
                'phase' => $row->phase,
                'phaseLabel' => __('plugins.generic.ompCollectionManager.phase.' . $row->phase),
                'chapterCount' => DB::table('ocm_proposed_chapters')->where('proposal_id', $row->proposal_id)->count(),
                'canDecide' => $bookIds === null && Phase::isUndecided($row->phase),
                'boardUrl' => Phase::isCollectionPhase($row->phase)
                    ? $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumeHandler::OP_BOARD, [(int) $row->submission_id])
                    : null,
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'proposals' => $proposals,
            'pressPath' => $context->getPath(),
        ]);

        return $this->show($request, 'proposals.tpl', __('plugins.generic.ompCollectionManager.proposals.title'));
    }

    public function send($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        $context = $request->getContext();
        $repository = new ProposalRepository();
        $proposal = $repository->getById((int) $request->getUserVar('proposalId'));
        if (!$proposal || $proposal->phase !== Phase::COLLECTION) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.error');
        }
        // Inviting chapter authors belongs to the volume; press managers keep
        // it because they accept the proposal and see the links first.
        if (!$this->isPressManager($request)
            && !(new VolumeEditors())->isVolumeEditor((int) $request->getUser()?->getId(), $proposal->submissionId)) {
            return $this->message($request, 'plugins.generic.ompCollectionManager.proposals.noAccess');
        }

        $states = new ChapterStateRepository();
        $chapterUsers = new ChapterUserRepository();
        $chapterDao = DAORegistry::getDAO('ChapterDAO');
        $mailer = new Mailer($context->getId(), (int) $request->getUser()->getId());
        $sentCount = 0;

        foreach ($repository->getChapters($proposal->id) as $proposed) {
            $state = $proposed->chapterId ? $states->getByChapterId($proposed->chapterId) : null;
            $chapter = $proposed->chapterId ? $chapterDao->getChapter($proposed->chapterId) : null;
            if (!$state || !$chapter || $state->isClosed() || $state->isDelivered()) {
                continue;
            }
            $title = $chapter->getLocalizedData('title');
            $title = is_array($title) ? (string) reset($title) : (string) $title;
            foreach ($chapterUsers->getForChapter($proposed->chapterId) as $chapterUser) {
                $author = Repo::author()->get($chapterUser->authorId);
                // Invitations go out once; reminders take over afterwards.
                if (!$author || (new EmailLogRepository())->wasSent(EmailLogRepository::EVENT_INVITATION, $proposed->chapterId, (string) $author->getEmail())) {
                    continue;
                }
                $mailable = new ChapterInvitation(
                    $context,
                    (string) $author->getFullName(),
                    $title,
                    (string) $state->deadline,
                    $request->url($context->getPath(), OmpCollectionManagerPlugin::PAGE, 'chapter', [$chapterUser->linkKey]),
                    $request->url($context->getPath(), OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_ABOUT, [$chapterUser->linkKey])
                );
                $sentCount += $mailer->sendEditorApproved(
                    $mailable,
                    [$author],
                    EmailLogRepository::EVENT_INVITATION,
                    $proposal->submissionId,
                    $proposed->chapterId
                );
            }
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'sentCount' => $sentCount,
            'suppressed' => Mailer::emailsSuppressed($context->getId()),
            'pressPath' => $context->getPath(),
        ]);
        return $this->show($request, 'proposalSent.tpl', __('plugins.generic.ompCollectionManager.proposals.title'));
    }

    protected function isPressManager($request): bool
    {
        $user = $request->getUser();
        $context = $request->getContext();
        if (!$user || !$context) {
            return false;
        }

        return $user->hasRole([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN], $context->getId());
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
        $templateMgr->addStyleSheet(
            'ompCollectionManagerEditor',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/editor.css',
            ['contexts' => 'backend']
        );

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }
}
