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
 *        chapter proposals, outline review, and per-chapter collection with
 *        author accounts and chapter-level review.
 */

namespace APP\plugins\generic\ompCollectionManager;

use APP\core\Application;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\pages\ChapterHandler;
use APP\plugins\generic\ompCollectionManager\pages\ProposalHandler;
use PKP\config\Config;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class OmpCollectionManagerPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if ($success && Config::getVar('general', 'installed')) {
            $this->upgradeSchema();
        }
        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('LoadHandler', $this->loadPageHandler(...));
            Hook::add('Mailer::Mailables', $this->registerMailable(...));
        }
        return $success;
    }

    public function registerMailable(string $hookName, array $args): bool
    {
        $args[0]->push(ChapterInvitation::class);

        return false;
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
        if ($args[0] !== ChapterHandler::PAGE) {
            return false;
        }
        $op = $args[1] ?? '';
        $args[3] = in_array($op, [ProposalHandler::OP_INDEX, ProposalHandler::OP_ACCEPT, ProposalHandler::OP_SEND], true)
            ? new ProposalHandler($this)
            : new ChapterHandler($this);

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
