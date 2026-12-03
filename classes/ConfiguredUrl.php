<?php

/**
 * @file classes/ConfiguredUrl.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ConfiguredUrl
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Page URLs built from config.inc.php alone, for emails sent outside
 *        a request of their own: OMP's web task runner runs after any
 *        visitor's request, whose host (or X-Forwarded-Host) must not end up
 *        in an author's one-click link.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use PKP\config\Config;

class ConfiguredUrl
{
    /** @param string[] $segments page, op and arguments */
    public static function forPress(string $contextPath, array $segments): string
    {
        return self::page(
            (string) Config::getVar('general', 'base_url'),
            Config::getVar('general', "base_url[{$contextPath}]") ?: null,
            (bool) Config::getVar('general', 'restful_urls'),
            $contextPath,
            $segments
        );
    }

    /**
     * As PKPRouter: an overridden press URL replaces the base URL and the
     * press path; otherwise base URL, index.php unless restful, press path.
     *
     * @param string[] $segments
     */
    public static function page(string $baseUrl, ?string $override, bool $restful, string $contextPath, array $segments): string
    {
        $parts = $override !== null
            ? [rtrim($override, '/')]
            : array_merge([rtrim($baseUrl, '/')], $restful ? [] : ['index.php'], [rawurlencode($contextPath)]);

        return implode('/', array_merge($parts, array_map('rawurlencode', $segments)));
    }
}
