<?php

/**
 * @file classes/volume/CitationStyles.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CitationStyles
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Citation styles a volume editor can pick: the presets, with the
 *        matching style in the Zotero style repository, and the styles
 *        uploaded to the press (key "custom-{id}"). "other" means: described
 *        in the citation notes only.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class CitationStyles
{
    public const OTHER = 'other';

    public const CUSTOM_PREFIX = 'custom-';

    public const CSL_NAMESPACE = 'http://purl.org/net/xbiblio/csl';

    /** Larger than any real CSL file; keeps the table small. */
    public const MAX_BYTES = 1048576;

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

    /** @return ?array{label: string, csl: string} a preset */
    public static function get(string $key): ?array
    {
        return self::PRESETS[$key] ?? null;
    }

    /** The uploaded style a key names, or null for presets, "other" and junk. */
    public static function customId(string $key): ?int
    {
        return preg_match('/^' . self::CUSTOM_PREFIX . '([1-9]\d*)$/', $key, $m) ? (int) $m[1] : null;
    }

    public static function customKey(int $id): string
    {
        return self::CUSTOM_PREFIX . $id;
    }

    /**
     * Check that a file is a CSL style and read what the picker shows.
     *
     * @return array{0: ?array{id: string, title: string}, 1: ?string} [style, error locale key]
     */
    public static function parse(string $xml): array
    {
        if (strlen($xml) > self::MAX_BYTES) {
            return [null, 'settings.guidelines.style.tooLarge'];
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // No network access and no entity expansion: the file is untrusted.
        $loaded = trim($xml) !== '' && $dom->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $dom->documentElement : null;
        if (!$root || $dom->doctype || $root->localName !== 'style' || $root->namespaceURI !== self::CSL_NAMESPACE) {
            return [null, 'settings.guidelines.style.invalid'];
        }

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('csl', self::CSL_NAMESPACE);
        $text = fn (string $query) => trim(preg_replace('/\s+/u', ' ', (string) $xpath->evaluate("string(/csl:style/csl:info/csl:$query)")));
        $title = $text('title');
        if ($title === '') {
            return [null, 'settings.guidelines.style.noTitle'];
        }

        return [['id' => mb_substr($text('id'), 0, 255), 'title' => mb_substr($title, 0, 255)], null];
    }
}
