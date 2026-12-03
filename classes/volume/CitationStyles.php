<?php

/**
 * @file classes/volume/CitationStyles.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CitationStyles
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Citation styles a volume editor can pick, with the matching style
 *        in the Zotero style repository. "other" means: described in the
 *        citation notes only.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class CitationStyles
{
    public const OTHER = 'other';

    /** @var array<string, array{label: string, csl: string}> */
    public const PRESETS = [
        'chicago-notes' => [
            'label' => 'Chicago Manual of Style 18th ed., notes and bibliography',
            'csl' => 'https://www.zotero.org/styles/chicago-notes-bibliography',
        ],
        'chicago-author-date' => [
            'label' => 'Chicago Manual of Style 18th ed., author-date',
            'csl' => 'https://www.zotero.org/styles/chicago-author-date',
        ],
        'apa' => [
            'label' => 'APA 7th ed.',
            'csl' => 'https://www.zotero.org/styles/apa',
        ],
        'harvard' => [
            'label' => 'Harvard (Cite Them Right)',
            'csl' => 'https://www.zotero.org/styles/harvard-cite-them-right',
        ],
        'mla' => [
            'label' => 'MLA 9th ed.',
            'csl' => 'https://www.zotero.org/styles/modern-language-association',
        ],
        'oscola' => [
            'label' => 'OSCOLA (Oxford University Standard for Citation of Legal Authorities)',
            'csl' => 'https://www.zotero.org/styles/oscola',
        ],
    ];

    /** @return ?array{label: string, csl: string} */
    public static function get(string $key): ?array
    {
        return self::PRESETS[$key] ?? null;
    }
}
