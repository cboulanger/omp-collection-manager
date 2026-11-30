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

use PKP\plugins\GenericPlugin;

class OmpCollectionManagerPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        if (parent::register($category, $path, $mainContextId)) {
            if ($this->getEnabled($mainContextId)) {
            }
            return true;
        }
        return false;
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
