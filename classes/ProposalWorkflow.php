<?php

/**
 * @file classes/ProposalWorkflow.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProposalWorkflow
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Accepting a proposal: record the decision, materialize the chapters
 *        and prepare one link per chapter author.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use InvalidArgumentException;

class ProposalWorkflow
{
    protected ProposalRepository $proposals;
    protected ChapterMaterializer $materializer;
    protected ChapterUserRepository $chapterUsers;

    public function __construct()
    {
        $this->proposals = new ProposalRepository();
        $this->materializer = new ChapterMaterializer();
        $this->chapterUsers = new ChapterUserRepository();
    }

    /**
     * @return array{chapters: int[], links: array<int, string>}
     */
    public function accept(Proposal $proposal, int $editorId, string $note = ''): array
    {
        if ($proposal->phase === Phase::COLLECTION) {
            throw new InvalidArgumentException('The proposal has already been accepted');
        }

        $chapterIds = $this->materializer->materialize($proposal);
        $this->proposals->recordDecision($proposal, $editorId, $note);

        $links = [];
        foreach ($this->proposals->getChapters($proposal->id) as $chapter) {
            if (!$chapter->chapterId) {
                continue;
            }
            $authorIds = \Illuminate\Support\Facades\DB::table('submission_chapter_authors')
                ->where('chapter_id', $chapter->chapterId)
                ->orderBy('seq')
                ->pluck('author_id')
                ->all();
            foreach ($authorIds as $authorId) {
                $chapterUser = $this->chapterUsers->create($chapter->chapterId, (int) $authorId);
                if ($chapterUser->isRegistered()) {
                    continue;
                }
                $links[$chapter->chapterId] = $chapterUser->linkKey;
            }
        }

        return ['chapters' => $chapterIds, 'links' => $links];
    }
}
