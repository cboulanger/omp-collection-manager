<?php

/**
 * @file plugins/generic/ompCollectionManager/OmpCollectionManagerPlugin.php
 *
 * Copyright (c) 2024 cboulanger
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class OmpCollectionManagerPlugin
 *
 * @brief OMP Collection Manager plugin.
 */

namespace APP\plugins\generic\ompCollectionManager;

use PKP\plugins\GenericPlugin;

class OmpCollectionManagerPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        if (parent::register($category, $path, $mainContextId)) {
            if ($this->getEnabled($mainContextId)) {
                // Register plugin functionality
            }
            return true;
        }
        return false;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.ompCollectionManager.name');
    }

    public function getDescription()
    {
        return __('plugins.generic.ompCollectionManager.description');
    }
}
