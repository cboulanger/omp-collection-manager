<?php

/**
 * @file OmpCollectionManagerPlugin.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class OmpCollectionManagerPlugin
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Pre-submission proposal pipeline for edited volumes: concept and
 *        chapter proposals, outline review, per-chapter collection with
 *        author accounts, and chapter review in hidden chapter submissions.
 */

namespace APP\plugins\generic\ompCollectionManager;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\BackendMenu;
use APP\plugins\generic\ompCollectionManager\classes\ChapterEmailPolicy;
use APP\plugins\generic\ompCollectionManager\classes\ChapterSubmissionRepository;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterMessage;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterOverdueReminder;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterReminder;
use APP\plugins\generic\ompCollectionManager\mailables\VolumeAnnouncement;
use APP\plugins\generic\ompCollectionManager\pages\ChapterAdminHandler;
use APP\plugins\generic\ompCollectionManager\pages\ChapterHandler;
use APP\plugins\generic\ompCollectionManager\pages\ProposalHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumeHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumePageHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumeSettingsHandler;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PKP\config\Config;
use PKP\facades\Locale;
use PKP\observers\events\MessageSendingFromContext;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\plugins\interfaces\HasTaskScheduler;
use PKP\scheduledTask\PKPScheduler;
use APP\plugins\generic\ompCollectionManager\classes\task\ChapterRemindersTask;
use PKP\security\Role;
use PKP\submission\Collector as SubmissionCollector;

class OmpCollectionManagerPlugin extends GenericPlugin implements HasTaskScheduler
{
    public const PAGE = 'ompCollectionManager';

    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && Config::getVar('general', 'installed')) {
            $this->upgradeSchema();
        }
        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('LoadHandler', $this->loadPageHandler(...));
            Hook::add('RestrictedSiteAccessPolicy::_getLoginExemptions', $this->exemptChapterLinks(...));
            Hook::add('Mailer::Mailables', $this->registerMailable(...));
            Hook::add('Submission::Collector', $this->hideChapterSubmissions(...));
            Hook::add('Locale::translate', $this->fallBackToEnglish(...));
            Hook::add('TemplateManager::setupBackendPage', [new BackendMenu(), 'handle']);
            Hook::add('TemplateManager::setupBackendPage', $this->addChapterWorkflowMenu(...));
            Event::listen(MessageSendingFromContext::class, [new ChapterEmailPolicy(), 'handle']);
        }
        return $success;
    }

    /**
     * The deadline reminders. Checked every minute, because OMP's built-in
     * task runner only starts a task in a minute it is due and a quiet site
     * may have no request at midnight; the task itself works once a day.
     */
    public function registerSchedules(PKPScheduler $scheduler): void
    {
        $scheduler
            ->addSchedule(new ChapterRemindersTask())
            ->everyMinute()
            ->name(ChapterRemindersTask::class)
            ->withoutOverlapping();
    }

    public function registerMailable(string $hookName, array $args): bool
    {
        $args[0]->push(ChapterInvitation::class);
        $args[0]->push(VolumeAnnouncement::class);
        $args[0]->push(ChapterMessage::class);
        $args[0]->push(ChapterReminder::class);
        $args[0]->push(ChapterOverdueReminder::class);

        return false;
    }

    /**
     * Chapter submissions are reached from the book's chapters board, so they
     * stay out of the press-wide editorial dashboard lists and counts. They
     * remain visible where they belong to the viewer: a volume editor's
     * "assigned to me", the author's own submissions, a reviewer's
     * assignments, and lookups by ID.
     */
    public function hideChapterSubmissions(string $hookName, array $args): bool
    {
        /** @var \Illuminate\Database\Query\Builder $query */
        $query = $args[0];
        /** @var SubmissionCollector $collector */
        $collector = $args[1];

        $ownView = $collector->submissionIds !== null
            || $collector->assignedTo !== null
            || $collector->isReviewedBy !== null
            || $collector->reviewIds !== null
            || ($collector->assignedWithRoles !== null && array_values($collector->assignedWithRoles) === [Role::ROLE_ID_AUTHOR]);

        if (!$ownView) {
            $query->whereNotIn('s.submission_id', fn ($sub) => $sub->select('submission_id')->from(ChapterSubmissionRepository::TABLE));
        }

        return false;
    }

    /**
     * A chapter submission opens in the same workflow view as a book, whose
     * menu offers marketing, chapters, publication formats, catalog entry and
     * other entries that belong to the book. The script removes them when
     * the open submission is one of the press's chapter submissions.
     */
    public function addChapterWorkflowMenu(string $hookName, array $args): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context) {
            return false;
        }

        $ids = DB::table(ChapterSubmissionRepository::TABLE . ' as cs')
            ->join('submissions as s', 's.submission_id', '=', 'cs.submission_id')
            ->where('s.context_id', $context->getId())
            ->pluck('cs.submission_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addJavaScript(
            'ompCollectionManagerChapterIds',
            'window.ompCollectionManager = Object.assign(window.ompCollectionManager || {}, '
                . json_encode(['chapterSubmissionIds' => $ids]) . ');',
            ['inline' => true, 'contexts' => ['backend'], 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        $templateMgr->addJavaScript(
            'ompCollectionManagerChapterWorkflowMenu',
            $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/chapterWorkflowMenu.js',
            ['contexts' => ['backend'], 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );

        return false;
    }

    /**
     * Show the English text instead of "##key##" when a translation is
     * missing. OMP's main branch has many strings that are not translated
     * yet (several hundred in German), which otherwise break the editorial
     * screens that volume editors and chapter authors use.
     */
    public function fallBackToEnglish(string $hookName, array $args): bool
    {
        $value = &$args[0];
        [, $key, $params, $number, $locale] = $args;
        if (!$locale || str_starts_with((string) $locale, 'en')) {
            return false;
        }
        $bundle = Locale::getBundle('en');
        $english = $number === null
            ? $bundle->translateSingular($key, $params)
            : $bundle->translatePlural($key, $number, $params);
        if ($english === null) {
            return false;
        }
        $value = $english;

        return true;
    }

    public function getInstallEmailTemplatesFile()
    {
        return $this->getPluginPath() . '/emailTemplates.xml';
    }

    public function getInstallMigration()
    {
        return new OcmSchemaMigration();
    }

    protected function upgradeSchema(): void
    {
        $installed = (int) $this->getSetting(Application::SITE_CONTEXT_ID, 'schemaVersion');
        if ($installed >= OcmSchemaMigration::SCHEMA_VERSION || !$this->getCurrentVersion()) {
            return;
        }
        // Templates first: up() records the new schema version, and a failed
        // template install must be retried on the next request.
        if ($installed < 3) {
            // Email templates are installed with the plugin; templates added
            // or changed in a later version have to be installed on upgrade.
            // Reinstalling replaces only the default text: a press's own
            // version of a template is stored separately and stays.
            $dao = Repo::emailTemplate()->dao;
            $file = $this->getInstallEmailTemplatesFile();
            $dao->installEmailTemplates($file, [], 'OCM_VOLUME_ANNOUNCEMENT', true);
            // The invitation now links to the volume page.
            $dao->installEmailTemplates($file, [], 'OCM_CHAPTER_INVITATION', false);
        }
        if ($installed < 4) {
            $dao = Repo::emailTemplate()->dao;
            $file = $this->getInstallEmailTemplatesFile();
            $dao->installEmailTemplates($file, [], 'OCM_CHAPTER_MESSAGE', true);
            // The invitation shows link texts instead of the long addresses.
            $dao->installEmailTemplates($file, [], 'OCM_CHAPTER_INVITATION', false);
        }
        if ($installed < 5) {
            // The emails are signed by the sender ({$signature}), not the press.
            $dao = Repo::emailTemplate()->dao;
            $file = $this->getInstallEmailTemplatesFile();
            foreach (['OCM_CHAPTER_INVITATION', 'OCM_CHAPTER_MESSAGE', 'OCM_VOLUME_ANNOUNCEMENT'] as $key) {
                $dao->installEmailTemplates($file, [], $key, false);
            }
        }
        if ($installed < 6) {
            // The deadline reminders.
            $dao = Repo::emailTemplate()->dao;
            $file = $this->getInstallEmailTemplatesFile();
            foreach (['OCM_CHAPTER_REMINDER', 'OCM_CHAPTER_OVERDUE'] as $key) {
                $dao->installEmailTemplates($file, [], $key, true);
            }
        }
        (new OcmSchemaMigration())->up();
    }

    /**
     * A press can require a login for the whole site ("restrict site
     * access"). Invited chapter authors have no account yet, so the
     * one-click link (account setup), declining from it and the volume
     * page with its downloads must stay reachable. Both are gated by the secret link key; every other
     * plugin page still requires a login.
     */
    public function exemptChapterLinks(string $hookName, array $args): bool
    {
        $request = Application::get()->getRequest();
        $router = $request->getRouter();
        if ($router instanceof \PKP\core\PKPPageRouter
            && $router->getRequestedPage($request) === self::PAGE
            && in_array($router->getRequestedOp($request), [...ChapterHandler::LOGIN_EXEMPT_OPS, ...VolumePageHandler::LOGIN_EXEMPT_OPS], true)) {
            // Called as Hook::call(..., [[&$exemptions]]): the list is $args[0][0].
            $args[0][0][] = self::PAGE;
        }

        return false;
    }

    public function loadPageHandler(string $hookName, array $args): bool
    {
        if ($args[0] !== self::PAGE) {
            return false;
        }
        $op = $args[1] ?? '';
        $args[3] = match (true) {
            in_array($op, ProposalHandler::OPS, true) => new ProposalHandler($this),
            in_array($op, ChapterAdminHandler::OPS, true) => new ChapterAdminHandler($this),
            in_array($op, VolumeHandler::OPS, true) => new VolumeHandler($this),
            in_array($op, VolumePageHandler::OPS, true) => new VolumePageHandler($this),
            in_array($op, VolumeSettingsHandler::OPS, true) => new VolumeSettingsHandler($this),
            default => new ChapterHandler($this),
        };

        return true;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.ompCollectionManager.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.ompCollectionManager.description');
    }
}
