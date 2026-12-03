<?php

/**
 * @file classes/volume/VolumeFileRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeFileRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Downloads of a volume page (template, style sheet, ...). The bytes
 *        live in core's files table; this table holds label and order.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;

class VolumeFileRepository
{
    private const TABLE = 'ocm_volume_files';

    /** @return list<object> ordered by seq */
    public function forBook(int $bookId): array
    {
        return DB::table(self::TABLE)
            ->where('submission_id', $bookId)
            ->orderBy('seq')
            ->orderBy('volume_file_id')
            ->get()
            ->all();
    }

    public function get(int $volumeFileId): ?object
    {
        return DB::table(self::TABLE)->where('volume_file_id', $volumeFileId)->first();
    }

    /** Size of the label and original_name columns, in characters. */
    public const TEXT_MAX = 255;

    /**
     * Where a volume file is stored: in the book's directory of the press
     * files, next to its submission files (presses/{id}/monographs/{id}).
     */
    public static function storagePath(int $contextId, int $bookId, string $extension): string
    {
        return Repo::submissionFile()->getSubmissionDir($contextId, $bookId) . '/volume/' . uniqid() . '.' . $extension;
    }

    /** Trims a label or file name and cuts it to the column size. */
    public static function clip(string $value): string
    {
        return mb_substr(trim($value), 0, self::TEXT_MAX);
    }

    public function add(int $bookId, int $fileId, string $label, string $originalName, int $userId): int
    {
        $seq = (int) DB::table(self::TABLE)->where('submission_id', $bookId)->max('seq');

        return (int) DB::table(self::TABLE)->insertGetId([
            'submission_id' => $bookId,
            'file_id' => $fileId,
            'label' => self::clip($label),
            'original_name' => self::clip($originalName),
            'seq' => $seq + 1,
            'date_uploaded' => Core::getCurrentDate(),
            'uploaded_by' => $userId,
        ], 'volume_file_id');
    }

    /** @param array<string, mixed> $fields column => value */
    public function update(int $volumeFileId, array $fields): void
    {
        foreach (array_intersect_key($fields, ['label' => 1, 'original_name' => 1]) as $name => $value) {
            $fields[$name] = self::clip((string) $value);
        }
        DB::table(self::TABLE)->where('volume_file_id', $volumeFileId)->update($fields);
    }

    /** Removes the row and the stored file. */
    public function delete(int $volumeFileId): void
    {
        $row = $this->get($volumeFileId);
        if (!$row) {
            return;
        }
        DB::table(self::TABLE)->where('volume_file_id', $volumeFileId)->delete();
        app()->get('file')->delete((int) $row->file_id);
    }

    public function deleteForBook(int $bookId): void
    {
        foreach ($this->forBook($bookId) as $row) {
            $this->delete((int) $row->volume_file_id);
        }
    }
}
