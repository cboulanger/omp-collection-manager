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

use APP\plugins\generic\ompCollectionManager\classes\Correspondents;
use Illuminate\Support\Facades\DB;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\Mailer;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\volume\AnnouncementRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\AnnouncementSender;
use APP\plugins\generic\ompCollectionManager\classes\volume\CitationStyleRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\CitationStyles;
use APP\plugins\generic\ompCollectionManager\classes\volume\DeadlineMover;
use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeAccess;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeFileRepository;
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

    public const SECTIONS = ['book', 'correspondence', 'timeline', 'guidelines', 'files', 'announcement', 'visibility'];

    /** Extensions accepted for downloads: those of chapter uploads, plus citation styles and templates. */
    public const FILE_EXTENSIONS = [...ChapterHandler::EXTENSIONS, 'csl', 'dotx', 'ott'];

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
            'sent' => $request->getUserVar('sent') !== null ? (int) $request->getUserVar('sent') : null,
        ]);
    }

    public function saveVolumeSettings($args, $request)
    {
        // A request larger than post_max_size arrives with an empty $_POST:
        // no book id, no CSRF token. Say why instead of "no access".
        if ($request->isPost() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            return $this->refuse($request, __(self::KEY . 'settings.files.tooLarge', ['size' => ini_get('post_max_size')]));
        }
        $proposal = VolumeAccess::manageable($request, (int) $request->getUserVar('bookId'));
        if (!$proposal || !$request->isPost() || !$request->checkCSRF()) {
            return $this->refuse($request);
        }
        $section = (string) $request->getUserVar('section');

        return match ($section) {
            'timeline' => $this->saveTimeline($request, $proposal),
            'guidelines', 'visibility' => $this->saveSettings($request, $proposal, $section),
            'correspondence' => $this->saveCorrespondence($request, $proposal),
            'files' => $this->saveFiles($request, $proposal),
            'announcement' => $this->saveAnnouncement($request, $proposal),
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

        $deadline = null;
        foreach ($rows as $row) {
            if ($row->isChapterDeadline) {
                $deadline = $row->date;
            }
        }
        // The timeline and the deadlines it moves are saved together or not at all.
        $moved = DB::transaction(function () use ($proposal, $rows, $deadline, $request) {
            (new MilestoneRepository())->replace($proposal->submissionId, $rows);

            return (new DeadlineMover())->apply($proposal, $deadline, (bool) $request->getUserVar('moveChapters'));
        });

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
            $id = (int) ($fields['id'] ?? 0);
            $rows[] = new Milestone(
                $id > 0 ? $id : null,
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
                    $values[$name] = is_string($posted[$name] ?? null) ? $posted[$name] : '';
                }
            }
            $contextId = (int) $request->getContext()->getId();
            if ((string) $request->getUserVar('action') === 'addStyle') {
                // The "+" next to the picker: store the style and pick it,
                // keeping what else was typed into the form.
                [$id, $error] = $this->storeCitationStyle($request, $contextId);
                if ($error) {
                    return $this->settingsPage($request, $proposal, $section, ['error' => $error, 'postedSettings' => $values, 'styleOpen' => true]);
                }
                $values['guidelines.citationStyle'] = CitationStyles::customKey($id);
            }
            if (!$this->isCitationStyle($values['guidelines.citationStyle'], $contextId)) {
                $values['guidelines.citationStyle'] = '';
            }
        }
        (new VolumeSettingsRepository())->saveMany($proposal->submissionId, $values);

        return $this->redirectTo($request, $proposal, $section);
    }

    protected function isCitationStyle(string $key, int $contextId): bool
    {
        $customId = CitationStyles::customId($key);

        return $key === '' || $key === CitationStyles::OTHER || CitationStyles::get($key)
            || ($customId && (new CitationStyleRepository())->get($contextId, $customId));
    }

    /**
     * Add the uploaded CSL file to the press's citation styles.
     *
     * @return array{0: ?int, 1: ?string} [style id, error message]
     */
    protected function storeCitationStyle($request, int $contextId): array
    {
        $upload = $_FILES['cslFile'] ?? null;
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return [null, __(self::KEY . 'settings.files.tooLarge', ['size' => ini_get('upload_max_filesize')])];
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            return [null, __(self::KEY . 'chapter.upload.missing')];
        }
        if (filesize($upload['tmp_name']) > CitationStyles::MAX_BYTES) {
            return [null, __(self::KEY . 'settings.guidelines.style.tooLarge')];
        }
        $xml = (string) file_get_contents($upload['tmp_name']);
        [$style, $parseError] = CitationStyles::parse($xml);
        if ($parseError) {
            return [null, __(self::KEY . $parseError)];
        }
        $id = (new CitationStyleRepository())->save($contextId, $style, $xml, basename((string) $upload['name']), (int) $request->getUser()->getId());

        return [$id, null];
    }

    /** Store the ticked people; only the book's candidates can be listed. */
    protected function saveCorrespondence($request, Proposal $proposal)
    {
        $candidates = array_map(
            fn (array $c) => strtolower($c['email']),
            (new Correspondents())->candidates($proposal->submissionId)
        );
        $posted = array_map(
            fn ($value) => strtolower(trim((string) $value)),
            array_filter((array) $request->getUserVar('correspondents'), 'is_scalar')
        );
        $emails = array_values(array_intersect($candidates, $posted));
        (new VolumeSettingsRepository())->saveMany($proposal->submissionId, [
            Correspondents::SETTING => $emails ? implode(',', $emails) : Correspondents::NONE,
        ]);

        return $this->redirectTo($request, $proposal, 'correspondence');
    }

    protected function saveFiles($request, Proposal $proposal)
    {
        $files = new VolumeFileRepository();
        $bookId = $proposal->submissionId;
        $action = (string) $request->getUserVar('action');
        $ids = array_map(fn ($row) => (int) $row->volume_file_id, $files->forBook($bookId));

        // Enter in a text field submits the form's hidden default button:
        // upload when a new file or label was entered, otherwise save the labels.
        if ($action === 'default') {
            $newFile = ($_FILES['volumeFile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $action = $newFile || trim((string) $request->getUserVar('label')) !== '' ? 'upload' : 'labels';
        }

        if ($action === 'upload') {
            $label = trim((string) $request->getUserVar('label'));
            if ($label === '') {
                return $this->settingsPage($request, $proposal, 'files', ['error' => __(self::KEY . 'settings.files.labelMissing')]);
            }
            [$fileId, $name, $error] = $this->storeUpload($request, 'volumeFile', $bookId);
            if ($error) {
                return $this->settingsPage($request, $proposal, 'files', ['error' => $error]);
            }
            $files->add($bookId, $fileId, $label, $name, (int) $request->getUser()->getId());
        } elseif ($action === 'labels') {
            foreach ((array) $request->getUserVar('labels') as $id => $label) {
                if (in_array((int) $id, $ids, true) && trim((string) $label) !== '') {
                    $files->update((int) $id, ['label' => trim((string) $label)]);
                }
            }
        } elseif (preg_match('/^(replace|delete|up|down)-(\d+)$/', $action, $m) && in_array((int) $m[2], $ids, true)) {
            $id = (int) $m[2];
            if ($m[1] === 'delete') {
                $files->delete($id);
            } elseif ($m[1] === 'replace') {
                [$fileId, $name, $error] = $this->storeUpload($request, 'replace' . $id, $bookId);
                if ($error) {
                    return $this->settingsPage($request, $proposal, 'files', ['error' => $error]);
                }
                $old = $files->get($id);
                $files->update($id, [
                    'file_id' => $fileId,
                    'original_name' => $name,
                    'date_uploaded' => \PKP\core\Core::getCurrentDate(),
                    'uploaded_by' => (int) $request->getUser()->getId(),
                ]);
                app()->get('file')->delete((int) $old->file_id);
            } else {
                $i = array_search($id, $ids, true);
                $j = $m[1] === 'up' ? $i - 1 : $i + 1;
                if (isset($ids[$j])) {
                    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                    foreach ($ids as $seq => $fileRowId) {
                        $files->update($fileRowId, ['seq' => $seq]);
                    }
                }
            }
        } else {
            return $this->refuse($request);
        }

        return $this->redirectTo($request, $proposal, 'files');
    }

    /**
     * Store an uploaded file in the press's files directory.
     *
     * @return array{0: ?int, 1: string, 2: ?string} [core file id, original name, error message]
     */
    protected function storeUpload($request, string $field, int $bookId): array
    {
        $upload = $_FILES[$field] ?? null;
        $name = $upload ? basename((string) $upload['name']) : '';
        if (in_array($upload['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return [null, $name, __(self::KEY . 'settings.files.tooLarge', ['size' => ini_get('upload_max_filesize')])];
        }
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            return [null, $name, __(self::KEY . 'chapter.upload.missing')];
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, self::FILE_EXTENSIONS, true)) {
            return [null, $name, __(self::KEY . 'chapter.upload.type', ['types' => implode(', ', self::FILE_EXTENSIONS)])];
        }
        $path = VolumeFileRepository::storagePath((int) $request->getContext()->getId(), $bookId, $extension);

        return [(int) app()->get('file')->add($upload['tmp_name'], $path), $name, null];
    }

    protected function saveAnnouncement($request, Proposal $proposal)
    {
        $body = trim((string) $request->getUserVar('body'));
        if ($body === '') {
            return $this->settingsPage($request, $proposal, 'announcement', ['error' => __(self::KEY . 'settings.announcement.empty')]);
        }
        $announcements = new AnnouncementRepository();
        $id = $announcements->post($proposal->submissionId, $body, (int) $request->getUser()->getId());
        $sent = null;
        if ($request->getUserVar('email')) {
            $context = $request->getContext();
            $book = Repo::submission()->get($proposal->submissionId);
            $sent = (new AnnouncementSender())->send(
                $context,
                (int) $request->getUser()->getId(),
                $proposal,
                (string) $book->getCurrentPublication()->getLocalizedFullTitle(),
                $body,
                fn (string $key) => $request->url($context->getPath(), OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_ABOUT, [$key])
            );
            if ($sent) {
                $announcements->markEmailed($id);
            }
        }

        return $this->redirectTo($request, $proposal, 'announcement', $sent === null ? [] : ['sent' => $sent]);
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
        $settings = array_merge((new VolumeSettingsRepository())->all($bookId), $extra['postedSettings'] ?? []);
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
                'id' => $m->id,
                'date' => $m->display(),
                'label' => $m->label,
                'isChapterDeadline' => $m->isChapterDeadline,
            ], $milestones),
            'deadlineCounts' => (new DeadlineMover())->counts($proposal),
            'moveChapters' => $extra['moveChapters'] ?? true,
            'settings' => $settings,
            'citationStyles' => array_map(fn ($preset) => $preset['label'], CitationStyles::PRESETS),
            'customCitationStyles' => array_column(array_map(fn ($style) => [
                'key' => CitationStyles::customKey((int) $style->citation_style_id),
                'label' => (string) $style->title,
            ], (new CitationStyleRepository())->forContext((int) $request->getContext()->getId())), 'label', 'key'),
            'styleOpen' => $extra['styleOpen'] ?? false,
            'saved' => $extra['saved'] ?? false,
            'moved' => $extra['moved'] ?? null,
            'error' => $extra['error'] ?? null,
            'sent' => $extra['sent'] ?? null,
            'fileRows' => array_map(fn ($row) => [
                'id' => (int) $row->volume_file_id,
                'label' => (string) $row->label,
                'name' => (string) $row->original_name,
                'date' => substr((string) $row->date_uploaded, 0, 10),
                'url' => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_FILE, [VolumePageHandler::FILE_BY_BOOK, $bookId, (int) $row->volume_file_id]),
            ], (new VolumeFileRepository())->forBook($bookId)),
            'fileExtensions' => '.' . implode(',.', self::FILE_EXTENSIONS),
            'recipientCount' => $section === 'announcement' ? count((new AnnouncementSender())->recipients($proposal)) : 0,
            'emailsSuppressed' => Mailer::emailsSuppressed((int) $request->getContext()->getId()),
            'correspondents' => $section === 'correspondence' ? (new Correspondents())->candidates($bookId) : [],
            'correspondentsNone' => ($settings[Correspondents::SETTING] ?? '') === Correspondents::NONE,
            'volumeFilesSection' => $this->plugin->getTemplateResource('volumeFilesSection.tpl'),
            'volumeAnnouncementSection' => $this->plugin->getTemplateResource('volumeAnnouncementSection.tpl'),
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

    protected function refuse($request, ?string $message = null)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign(['message' => $message ?? __(self::KEY . 'volume.noAccess')]);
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
