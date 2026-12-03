<?php

/**
 * @file classes/VolumeOverview.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeOverview
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Combines the contribution track (plugin) and the review track (core,
 *        via the chapter submission) of every chapter of a volume.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use PKP\db\DAORegistry;

class VolumeOverview
{
    protected ProposalRepository $proposals;
    protected ChapterStateRepository $states;
    protected ChapterUserRepository $chapterUsers;
    protected ChapterSubmissionRepository $chapterSubmissions;

    public function __construct()
    {
        $this->proposals = new ProposalRepository();
        $this->states = new ChapterStateRepository();
        $this->chapterUsers = new ChapterUserRepository();
        $this->chapterSubmissions = new ChapterSubmissionRepository();
    }

    /** @return ChapterRow[] in book order */
    public function chapters(Proposal $proposal): array
    {
        /** @var \APP\monograph\ChapterDAO $chapterDao */
        $chapterDao = DAORegistry::getDAO('ChapterDAO');
        $links = $this->chapterSubmissions->getForBook($proposal->submissionId);

        $rows = [];
        foreach ($this->proposals->getChapters($proposal->id) as $proposed) {
            if (!$proposed->chapterId) {
                continue;
            }
            $chapter = $chapterDao->getChapter($proposed->chapterId);
            if (!$chapter) {
                continue;
            }
            $row = new ChapterRow();
            $row->chapterId = $proposed->chapterId;
            $row->number = $proposed->seq;
            $title = $chapter->getLocalizedData('title');
            $row->title = is_array($title) ? (string) reset($title) : (string) $title;
            $row->state = $this->states->getByChapterId($proposed->chapterId);
            $row->chapterUser = $this->chapterUsers->getForChapter($proposed->chapterId)[0] ?? null;
            $author = $row->chapterUser ? Repo::author()->get($row->chapterUser->authorId) : null;
            $row->authorName = $author ? (string) $author->getFullName() : $proposed->authorName;
            $row->authorNames = array_values(array_filter(
                $chapter->getAuthors()->map(fn ($a) => trim((string) $a->getFullName()))->all(),
                fn (string $name) => $name !== ''
            ));

            $link = $links[$proposed->chapterId] ?? null;
            $row->chapterSubmissionId = $link ? (int) $link->submission_id : null;
            $row->rolledUpFileId = $link && $link->rolled_up_file_id ? (int) $link->rolled_up_file_id : null;
            $row->review = ChapterReviewStatus::forSubmission(
                $row->chapterSubmissionId ? Repo::submission()->get($row->chapterSubmissionId) : null
            );
            $rows[] = $row;
        }

        return $rows;
    }

    public function forChapter(int $chapterId): ?ChapterRow
    {
        $proposalId = \Illuminate\Support\Facades\DB::table('ocm_proposed_chapters')->where('chapter_id', $chapterId)->value('proposal_id');
        $proposal = $proposalId ? $this->proposals->getById((int) $proposalId) : null;
        if (!$proposal) {
            return null;
        }
        foreach ($this->chapters($proposal) as $row) {
            if ($row->chapterId === $chapterId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array<string, ChapterRow[]> board column => rows
     */
    public function board(Proposal $proposal): array
    {
        $columns = array_fill_keys(ChapterRow::COLUMNS, []);
        foreach ($this->chapters($proposal) as $row) {
            $columns[$row->column()][] = $row;
        }

        return $columns;
    }
}
