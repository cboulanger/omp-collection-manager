<?php

/**
 * @file classes/ProposalWorkflow.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProposalWorkflow
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Deciding on a proposal: accept (materialize the chapters and prepare
 *        one link per chapter author) or decline.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use Illuminate\Support\Facades\DB;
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
     * Accept a proposal: record the decision, create the chapters and one link
     * per chapter author. Sends no email (R1, R2).
     *
     * @return array{chapters: int[], links: array<int, string>}
     */
    public function accept(Proposal $proposal, int $editorId, string $note = ''): array
    {
        $this->moveToDecision($proposal);
        Phase::assertTransition($proposal->phase, Phase::COLLECTION);

        $chapterIds = $this->materializer->materialize($proposal);
        $this->proposals->recordDecision($proposal, $editorId, $note, Phase::COLLECTION);

        $links = [];
        foreach ($this->proposals->getChapters($proposal->id) as $chapter) {
            if (!$chapter->chapterId) {
                continue;
            }
            $authorIds = DB::table('submission_chapter_authors')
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

    /**
     * Decline a proposal. No chapters are created and nobody is emailed; the
     * book submission stays in OMP and can be handled there.
     */
    public function decline(Proposal $proposal, int $editorId, string $note = ''): void
    {
        $this->moveToDecision($proposal);
        Phase::assertTransition($proposal->phase, Phase::DECLINED);
        $this->proposals->recordDecision($proposal, $editorId, $note, Phase::DECLINED);
    }

    /**
     * A decision can be taken without review: walk the proposal to the
     * decision phase through the allowed transitions.
     */
    protected function moveToDecision(Proposal $proposal): void
    {
        if (!Phase::isUndecided($proposal->phase)) {
            throw new InvalidArgumentException("A proposal in phase {$proposal->phase} cannot be decided");
        }
        if ($proposal->phase !== Phase::DECISION) {
            $this->proposals->setPhase($proposal, Phase::DECISION);
        }
    }
}
