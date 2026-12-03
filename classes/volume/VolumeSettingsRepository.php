<?php

/**
 * @file classes/volume/VolumeSettingsRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeSettingsRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Settings of a volume page: author guidelines, contact and what the
 *        authors get to see. One row per setting; an empty value is no row.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use Illuminate\Support\Facades\DB;

class VolumeSettingsRepository
{
    private const TABLE = 'ocm_volume_settings';

    /** Guideline fields in the order the page shows them. */
    public const GUIDELINES = [
        'guidelines.length',
        'guidelines.language',
        'guidelines.citationStyle',
        'guidelines.abstract',
        'guidelines.fileFormat',
        'guidelines.figures',
        'guidelines.licence',
        'guidelines.review',
    ];

    public const VISIBILITY = [
        'visibility.progress' => true,
        'visibility.toc' => true,
        'visibility.tocAuthors' => false,
    ];

    public const KEYS = [
        ...self::GUIDELINES,
        'guidelines.citationNotes',
        'guidelines.houseStyle',
        'contact',
        'correspondents',
        'visibility.progress',
        'visibility.toc',
        'visibility.tocAuthors',
    ];

    /** @return array<string, string> */
    public function all(int $bookId): array
    {
        return DB::table(self::TABLE)
            ->where('submission_id', $bookId)
            ->pluck('setting_value', 'setting_name')
            ->map(fn ($value) => (string) $value)
            ->all();
    }

    public function get(int $bookId, string $name, string $default = ''): string
    {
        $value = DB::table(self::TABLE)
            ->where('submission_id', $bookId)
            ->where('setting_name', $name)
            ->value('setting_value');

        return $value === null ? $default : (string) $value;
    }

    public function bool(int $bookId, string $name, bool $default): bool
    {
        $value = $this->get($bookId, $name, $default ? '1' : '0');

        return $value === '1';
    }

    /**
     * @param array<string, string> $values names outside KEYS are ignored
     */
    public function saveMany(int $bookId, array $values): void
    {
        DB::transaction(function () use ($bookId, $values) {
            foreach ($values as $name => $value) {
                if (!in_array($name, self::KEYS, true)) {
                    continue;
                }
                $value = trim((string) $value);
                if ($value === '') {
                    DB::table(self::TABLE)->where('submission_id', $bookId)->where('setting_name', $name)->delete();
                    continue;
                }
                DB::table(self::TABLE)->updateOrInsert(
                    ['submission_id' => $bookId, 'setting_name' => $name],
                    ['setting_value' => $value]
                );
            }
        });
    }

    public function deleteForBook(int $bookId): void
    {
        DB::table(self::TABLE)->where('submission_id', $bookId)->delete();
    }
}
