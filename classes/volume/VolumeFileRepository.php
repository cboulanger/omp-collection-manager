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

    public function add(int $bookId, int $fileId, string $label, string $originalName, int $userId): int
    {
        $seq = (int) DB::table(self::TABLE)->where('submission_id', $bookId)->max('seq');

        return (int) DB::table(self::TABLE)->insertGetId([
            'submission_id' => $bookId,
            'file_id' => $fileId,
            'label' => $label,
            'original_name' => $originalName,
            'seq' => $seq + 1,
            'date_uploaded' => Core::getCurrentDate(),
            'uploaded_by' => $userId,
        ], 'volume_file_id');
    }

    /** @param array<string, mixed> $fields column => value */
    public function update(int $volumeFileId, array $fields): void
    {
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
