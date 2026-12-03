<?php

/**
 * @file classes/volume/CitationStyleRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class CitationStyleRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief CSL styles uploaded to a press. Every volume of the press can pick
 *        them; uploading a style with the same CSL id again replaces it.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use Illuminate\Support\Facades\DB;

class CitationStyleRepository
{
    private const TABLE = 'ocm_citation_styles';

    /** @return list<object> the press's styles, by title */
    public function forContext(int $contextId): array
    {
        return DB::table(self::TABLE)
            ->select('citation_style_id', 'title', 'file_name')
            ->where('context_id', $contextId)
            ->orderBy('title')
            ->get()
            ->all();
    }

    /** A style of this press, with its CSL; null for another press's. */
    public function get(int $contextId, int $id): ?object
    {
        return DB::table(self::TABLE)
            ->where('context_id', $contextId)
            ->where('citation_style_id', $id)
            ->first();
    }

    /**
     * Store a style, or replace the press's style with the same CSL id.
     *
     * @param array{id: string, title: string} $style as CitationStyles::parse() read it
     * @return int the style's row id
     */
    public function save(int $contextId, array $style, string $xml, string $fileName, int $userId): int
    {
        $values = [
            'title' => $style['title'],
            'file_name' => mb_substr($fileName, 0, 255),
            'csl' => $xml,
            'date_uploaded' => \PKP\core\Core::getCurrentDate(),
            'uploaded_by' => $userId,
        ];
        $existing = $style['id'] === '' ? null : DB::table(self::TABLE)
            ->where('context_id', $contextId)
            ->where('style_id', $style['id'])
            ->value('citation_style_id');
        if ($existing) {
            DB::table(self::TABLE)->where('citation_style_id', $existing)->update($values);

            return (int) $existing;
        }

        return (int) DB::table(self::TABLE)->insertGetId(
            ['context_id' => $contextId, 'style_id' => $style['id']] + $values,
            'citation_style_id'
        );
    }
}
