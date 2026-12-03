<?php

/**
 * @file pages/VolumeSettingsHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeSettingsHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The "Volume page" and "Settings" tabs of a volume in the dashboard,
 *        for its volume editors and press managers.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\volume\CitationStyles;
use APP\plugins\generic\ompCollectionManager\classes\volume\DeadlineMover;
use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeAccess;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumePage;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeSettingsRepository;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use PKP\security\authorization\ContextRequiredPolicy;

class VolumeSettingsHandler extends Handler
{
    public const OP_PAGE = 'volumePage';
    public const OP_SETTINGS = 'volumeSettings';
    public const OP_SAVE = 'saveVolumeSettings';
    public const OPS = [self::OP_PAGE, self::OP_SETTINGS, self::OP_SAVE];

    public const SECTIONS = ['book', 'timeline', 'guidelines', 'files', 'announcement', 'visibility'];

    private const KEY = 'plugins.generic.ompCollectionManager.';

    public function __construct(protected OmpCollectionManagerPlugin $plugin)
    {
        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    /** The volume page as authors see it, without the "Your chapter" box. */
    public function volumePage($args, $request)
    {
        $proposal = VolumeAccess::manageable($request, (int) ($args[0] ?? 0));
        if (!$proposal) {
            return $this->refuse($request);
        }
        $vars = $this->page($request, $proposal);

        return $this->show($request, 'volumePreview.tpl', $proposal, self::OP_PAGE, $vars);
    }

    public function volumeSettings($args, $request)
    {
        $proposal = VolumeAccess::manageable($request, (int) ($args[0] ?? 0));
        if (!$proposal) {
            return $this->refuse($request);
        }
        $section = in_array($request->getUserVar('section'), self::SECTIONS, true) ? $request->getUserVar('section') : 'book';

        return $this->settingsPage($request, $proposal, $section, [
            'saved' => (bool) $request->getUserVar('saved'),
            'moved' => $request->getUserVar('moved') !== null ? (int) $request->getUserVar('moved') : null,
        ]);
    }

    public function saveVolumeSettings($args, $request)
    {
        $proposal = VolumeAccess::manageable($request, (int) $request->getUserVar('bookId'));
        if (!$proposal || !$request->isPost() || !$request->checkCSRF()) {
            return $this->refuse($request);
        }
        $section = (string) $request->getUserVar('section');

        return match ($section) {
            'timeline' => $this->saveTimeline($request, $proposal),
            'guidelines', 'visibility' => $this->saveSettings($request, $proposal, $section),
            default => $this->refuse($request),
        };
    }

    // ------------------------------------------------------------------

    protected function saveTimeline($request, Proposal $proposal)
    {
        $rows = $this->postedMilestones($request);
        $action = (string) $request->getUserVar('action');

        // Add, remove and move change the form only; Save stores it.
        if ($action !== 'save') {
            if ($action === 'add') {
                $rows[] = new Milestone(null, count($rows), '', null, null, false);
            } elseif (preg_match('/^(remove|up|down)-(\d+)$/', $action, $m) && isset($rows[(int) $m[2]])) {
                $i = (int) $m[2];
                if ($m[1] === 'remove') {
                    array_splice($rows, $i, 1);
                } else {
                    $j = $m[1] === 'up' ? $i - 1 : $i + 1;
                    if (isset($rows[$j])) {
                        [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]];
                    }
                }
            }

            return $this->settingsPage($request, $proposal, 'timeline', ['milestones' => $rows, 'moveChapters' => (bool) $request->getUserVar('moveChapters')]);
        }

        $rows = array_values(array_filter($rows, fn (Milestone $m) => trim($m->label) !== '' || $m->display() !== ''));
        if ($error = Timeline::validate($rows)) {
            return $this->settingsPage($request, $proposal, 'timeline', ['milestones' => $rows, 'error' => __($error), 'moveChapters' => (bool) $request->getUserVar('moveChapters')]);
        }

        (new MilestoneRepository())->replace($proposal->submissionId, $rows);
        $deadline = null;
        foreach ($rows as $row) {
            if ($row->isChapterDeadline) {
                $deadline = $row->date;
            }
        }
        $moved = (new DeadlineMover())->apply($proposal, $deadline, (bool) $request->getUserVar('moveChapters'));

        return $this->redirectTo($request, $proposal, 'timeline', ['moved' => $moved]);
    }

    /** @return Milestone[] in form order */
    protected function postedMilestones($request): array
    {
        $posted = (array) $request->getUserVar('milestones');
        $deadlineIndex = $request->getUserVar('chapterDeadline');
        $rows = [];
        foreach (array_values($posted) as $i => $fields) {
            [$date, $dateText] = Timeline::parseDateInput((string) ($fields['date'] ?? ''));
            $rows[] = new Milestone(
                null,
                $i,
                trim((string) ($fields['label'] ?? '')),
                $date,
                $dateText,
                $deadlineIndex !== null && $deadlineIndex !== '' && (int) $deadlineIndex === $i
            );
        }

        return $rows;
    }

    protected function saveSettings($request, Proposal $proposal, string $section)
    {
        $posted = (array) $request->getUserVar('settings');
        $values = [];
        if ($section === 'visibility') {
            foreach (array_keys(VolumeSettingsRepository::VISIBILITY) as $name) {
                $values[$name] = !empty($posted[$name]) ? '1' : '0';
            }
        } else {
            foreach (VolumeSettingsRepository::KEYS as $name) {
                if (str_starts_with($name, 'guidelines.') || $name === 'contact') {
                    $values[$name] = (string) ($posted[$name] ?? '');
                }
            }
            $style = $values['guidelines.citationStyle'];
            if ($style !== '' && $style !== CitationStyles::OTHER && !CitationStyles::get($style)) {
                $values['guidelines.citationStyle'] = '';
            }
        }
        (new VolumeSettingsRepository())->saveMany($proposal->submissionId, $values);

        return $this->redirectTo($request, $proposal, $section);
    }

    protected function redirectTo($request, Proposal $proposal, string $section, array $extra = [])
    {
        return $request->redirect(null, OmpCollectionManagerPlugin::PAGE, self::OP_SETTINGS, [$proposal->submissionId], ['section' => $section, 'saved' => 1] + $extra);
    }

    protected function settingsPage($request, Proposal $proposal, string $section, array $extra = [])
    {
        $bookId = $proposal->submissionId;
        $page = $this->page($request, $proposal);
        $book = Repo::submission()->get($bookId);
        $milestones = $extra['milestones'] ?? (new MilestoneRepository())->forBook($bookId);
        if (!$milestones && !isset($extra['milestones'])) {
            // First use: start from the volume deadline, so nothing changes until saved.
            $milestones = [new Milestone(null, 0, __(self::KEY . 'settings.timeline.defaultLabel'), $proposal->deadlineDefault, null, $proposal->deadlineDefault !== null)];
        }
        $settings = (new VolumeSettingsRepository())->all($bookId);
        foreach (VolumeSettingsRepository::VISIBILITY as $name => $default) {
            $settings[$name] ??= $default ? '1' : '0';
        }

        $vars = array_merge($page, [
            'section' => $section,
            'sections' => array_map(fn ($key) => [
                'key' => $key,
                'label' => __(self::KEY . 'settings.section.' . $key),
                'url' => $request->url(null, OmpCollectionManagerPlugin::PAGE, self::OP_SETTINGS, [$bookId], ['section' => $key]),
            ], self::SECTIONS),
            'bookId' => $bookId,
            'bookWorkflowUrl' => Repo::submission()->getWorkflowUrlByUserRoles($book, (int) $request->getUser()->getId()),
            'abstractText' => trim(strip_tags((string) $page['abstract'])),
            'milestones' => array_map(fn (Milestone $m) => [
                'date' => $m->display(),
                'label' => $m->label,
                'isChapterDeadline' => $m->isChapterDeadline,
            ], $milestones),
            'deadlineCounts' => (new DeadlineMover())->counts($proposal),
            'moveChapters' => $extra['moveChapters'] ?? true,
            'settings' => $settings,
            'citationStyles' => array_map(fn ($preset) => $preset['label'], CitationStyles::PRESETS),
            'saved' => $extra['saved'] ?? false,
            'moved' => $extra['moved'] ?? null,
            'error' => $extra['error'] ?? null,
        ]);

        return $this->show($request, 'volumeSettings.tpl', $proposal, self::OP_SETTINGS, $vars);
    }

    protected function page($request, Proposal $proposal): array
    {
        $bookId = $proposal->submissionId;

        return (new VolumePage($proposal))->build(
            null,
            fn (int $id) => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_FILE, [VolumePageHandler::FILE_BY_BOOK, $bookId, $id]),
            null,
            null,
            null
        );
    }

    protected function refuse($request)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(['message' => __(self::KEY . 'volume.noAccess')]);
        $this->setupBackend($request, __(self::KEY . 'menu.volumes'));

        return $templateMgr->display($this->plugin->getTemplateResource('editorMessage.tpl'));
    }

    protected function show($request, string $template, Proposal $proposal, string $current, array $vars)
    {
        $bookId = $proposal->submissionId;
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(array_merge($vars, [
            'volumeContent' => $this->plugin->getTemplateResource('volumeContent.tpl'),
            'volumeTabs' => $this->plugin->getTemplateResource('volumeTabs.tpl'),
            'tabs' => self::tabs($request, $bookId, $current),
            'proposalsUrl' => $request->url(null, OmpCollectionManagerPlugin::PAGE, 'proposals'),
            'phaseLabel' => __(self::KEY . 'phase.' . $proposal->phase),
        ]));
        $this->setupBackend($request, (string) ($vars['bookTitle'] ?? ''));

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }

    /** The tab bar of a volume, shared with the chapters board. */
    public static function tabs($request, int $bookId, string $current): array
    {
        $tabs = [];
        foreach ([VolumeHandler::OP_BOARD => 'board', self::OP_PAGE => 'page', self::OP_SETTINGS => 'settings'] as $op => $key) {
            $tabs[] = [
                'label' => __(self::KEY . 'volumeTabs.' . $key),
                'url' => $request->url(null, OmpCollectionManagerPlugin::PAGE, $op, [$bookId]),
                'current' => $op === $current,
            ];
        }

        return $tabs;
    }

    protected function setupBackend($request, string $title): void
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
    }
}
