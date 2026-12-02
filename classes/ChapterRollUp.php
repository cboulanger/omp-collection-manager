<?php

/**
 * @file classes/ChapterRollUp.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterRollUp
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Brings accepted chapters back into the book once every chapter is
 *        accepted or closed (issue #3, decision 3: files are copied).
 *
 * The newest manuscript of each accepted chapter submission is copied into the
 * book as a Chapter Manuscript linked to the chapter. The chapter submissions
 * keep their full review history. The book stays where it is in the OMP
 * workflow; the editors move it on with a normal core decision.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PKP\submissionFile\SubmissionFile;

class ChapterRollUp
{
    /** File stages a chapter's final text can be in, newest stage first. */
    public const SOURCE_STAGES = [
        SubmissionFile::SUBMISSION_FILE_FINAL,
        SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION,
        SubmissionFile::SUBMISSION_FILE_INTERNAL_REVIEW_REVISION,
        SubmissionFile::SUBMISSION_FILE_SUBMISSION,
    ];

    protected ProposalRepository $proposals;
    protected VolumeOverview $overview;
    protected ChapterSubmissionRepository $chapterSubmissions;

    public function __construct()
    {
        $this->proposals = new ProposalRepository();
        $this->overview = new VolumeOverview();
        $this->chapterSubmissions = new ChapterSubmissionRepository();
    }

    /**
     * Chapters that still block the roll-up: neither accepted nor closed.
     *
     * @return ChapterRow[]
     */
    public function blockers(Proposal $proposal): array
    {
        return array_values(array_filter(
            $this->overview->chapters($proposal),
            fn (ChapterRow $row) => !$row->isSettled()
        ));
    }

    public function canRollUp(Proposal $proposal): bool
    {
        return $proposal->phase === Phase::COLLECTION && !$this->blockers($proposal);
    }

    /**
     * @return int Number of chapter files copied into the book
     */
    public function rollUp(Proposal $proposal, ?int $userId = null): int
    {
        if (!$this->canRollUp($proposal)) {
            throw new InvalidArgumentException('Some chapters are neither accepted nor closed yet');
        }

        $copied = 0;
        foreach ($this->overview->chapters($proposal) as $row) {
            if ($row->review->status !== ChapterReviewStatus::ACCEPTED || !$row->chapterSubmissionId) {
                continue;
            }
            $link = $this->chapterSubmissions->getByChapterId($row->chapterId);
            if ($link && $link->rolled_up_file_id) {
                continue;
            }
            $source = $this->latestManuscript($row->chapterSubmissionId);
            if (!$source) {
                continue;
            }
            $fileId = $this->copyIntoBook($source, $proposal->submissionId, $row->chapterId, $userId);
            $this->chapterSubmissions->markRolledUp($row->chapterId, $fileId);
            $copied++;
        }

        $this->proposals->setPhase($proposal, Phase::COMPLETE);

        return $copied;
    }

    public function latestManuscript(int $chapterSubmissionId): ?SubmissionFile
    {
        foreach (self::SOURCE_STAGES as $fileStage) {
            $file = Repo::submissionFile()->getCollector()
                ->filterBySubmissionIds([$chapterSubmissionId])
                ->filterByFileStages([$fileStage])
                ->getMany()
                ->sortByDesc(fn (SubmissionFile $f) => $f->getData('updatedAt') . sprintf('%012d', $f->getId()))
                ->first();
            if ($file) {
                return $file;
            }
        }

        return null;
    }

    protected function copyIntoBook(SubmissionFile $source, int $bookSubmissionId, int $chapterId, ?int $userId): int
    {
        $book = Repo::submission()->get($bookSubmissionId);
        $contextId = (int) $book->getData('contextId');
        $fileService = app()->get('file');
        $stored = $fileService->get((int) $source->getData('fileId'));
        $extension = pathinfo((string) $stored->path, PATHINFO_EXTENSION);

        $tmp = tempnam(sys_get_temp_dir(), 'ocm');
        file_put_contents($tmp, $fileService->fs->read($stored->path));
        $dir = Repo::submissionFile()->getSubmissionDir($contextId, $bookSubmissionId);
        $fileId = $fileService->add($tmp, $dir . '/' . uniqid() . ($extension ? '.' . $extension : ''));
        @unlink($tmp);

        $genre = DB::table('genres')->where('context_id', $contextId)->where('entry_key', 'CHAPTER')->first();

        return Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
            'submissionId' => $bookSubmissionId,
            'fileId' => $fileId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_SUBMISSION,
            'genreId' => $genre?->genre_id,
            'chapterId' => $chapterId,
            'name' => $source->getData('name'),
            'uploaderUserId' => $userId ?? $source->getData('uploaderUserId'),
            'viewable' => false,
        ]));
    }
}
