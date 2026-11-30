<?php

/**
 * @file plugins/generic/ompCollectionManager/index.php
 *
 * Copyright (c) 2024 cboulanger
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Bootstrap for the OMP Collection Manager plugin.
 */

return new class {
    public function register($category, $path, $mainContextId = null) {
        import('plugins.generic.ompCollectionManager.OmpCollectionManagerPlugin');
        return parent::register($category, $path, $mainContextId);
    }
};
