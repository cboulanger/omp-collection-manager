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
use APP\plugins\generic\ompCollectionManager\classes\BackendMenu;
use APP\plugins\generic\ompCollectionManager\classes\ChapterEmailPolicy;
use APP\plugins\generic\ompCollectionManager\classes\ChapterSubmissionRepository;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\pages\ChapterHandler;
use APP\plugins\generic\ompCollectionManager\pages\ProposalHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumeHandler;
use Illuminate\Support\Facades\Event;
use PKP\config\Config;
use PKP\facades\Locale;
use PKP\observers\events\MessageSendingFromContext;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\submission\Collector as SubmissionCollector;

class OmpCollectionManagerPlugin extends GenericPlugin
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
            Hook::add('Mailer::Mailables', $this->registerMailable(...));
            Hook::add('Submission::Collector', $this->hideChapterSubmissions(...));
            Hook::add('Locale::translate', $this->fallBackToEnglish(...));
            Hook::add('TemplateManager::setupBackendPage', [new BackendMenu(), 'handle']);
            Event::listen(MessageSendingFromContext::class, [new ChapterEmailPolicy(), 'handle']);
        }
        return $success;
    }

    public function registerMailable(string $hookName, array $args): bool
    {
        $args[0]->push(ChapterInvitation::class);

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
        (new OcmSchemaMigration())->up();
    }

    public function loadPageHandler(string $hookName, array $args): bool
    {
        if ($args[0] !== self::PAGE) {
            return false;
        }
        $op = $args[1] ?? '';
        $args[3] = match (true) {
            in_array($op, ProposalHandler::OPS, true) => new ProposalHandler($this),
            in_array($op, VolumeHandler::OPS, true) => new VolumeHandler($this),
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
