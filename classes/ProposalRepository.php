<?php

/**
 * @file classes/ProposalRepository.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ProposalRepository
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Persistence for proposals and their proposed chapters.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\plugins\generic\ompCollectionManager\classes\volume\AnnouncementRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeFileRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeSettingsRepository;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PKP\core\Core;

class ProposalRepository
{
    private const PROPOSALS = 'ocm_proposals';
    private const CHAPTERS = 'ocm_proposed_chapters';

    public function getBySubmissionId(int $submissionId): ?Proposal
    {
        $row = DB::table(self::PROPOSALS)->where('submission_id', $submissionId)->first();
        return $row ? Proposal::fromRow($row) : null;
    }

    public function getById(int $proposalId): ?Proposal
    {
        $row = DB::table(self::PROPOSALS)->where('proposal_id', $proposalId)->first();
        return $row ? Proposal::fromRow($row) : null;
    }

    public function create(
        int $submissionId,
        array $concept,
        ?array $outline = null,
        ?string $deadlineDefault = null
    ): Proposal {
        if ($this->getBySubmissionId($submissionId) !== null) {
            throw new InvalidArgumentException("Submission {$submissionId} already has a proposal.");
        }

        $now = Core::getCurrentDate();
        $proposalId = DB::table(self::PROPOSALS)->insertGetId([
            'submission_id' => $submissionId,
            'concept' => Proposal::encodeLocalized($concept),
            'outline' => $outline === null ? null : Proposal::encodeLocalized($outline),
            'phase' => Phase::PROPOSAL,
            'deadline_default' => $deadlineDefault,
            'date_created' => $now,
            'date_modified' => $now,
        ]);

        return $this->getById((int) $proposalId);
    }

    public function save(Proposal $proposal): void
    {
        DB::table(self::PROPOSALS)->where('proposal_id', $proposal->id)->update([
            'concept' => Proposal::encodeLocalized($proposal->concept),
            'outline' => $proposal->outline === null ? null : Proposal::encodeLocalized($proposal->outline),
            'deadline_default' => $proposal->deadlineDefault,
            'decision_note' => $proposal->decisionNote,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function setPhase(Proposal $proposal, string $phase): void
    {
        Phase::assertTransition($proposal->phase, $phase);
        DB::table(self::PROPOSALS)->where('proposal_id', $proposal->id)->update([
            'phase' => $phase,
            'date_modified' => Core::getCurrentDate(),
        ]);
        $proposal->phase = $phase;
    }

    public function markSubmitted(Proposal $proposal): void
    {
        $now = Core::getCurrentDate();
        DB::table(self::PROPOSALS)->where('proposal_id', $proposal->id)->update([
            'date_submitted' => $now,
            'date_modified' => $now,
        ]);
        $proposal->dateSubmitted = $now;
    }

    public function recordDecision(Proposal $proposal, int $decidedBy, string $note, string $phase = Phase::COLLECTION): void
    {
        $now = Core::getCurrentDate();
        DB::table(self::PROPOSALS)->where('proposal_id', $proposal->id)->update([
            'phase' => $phase,
            'date_decided' => $now,
            'decided_by' => $decidedBy,
            'decision_note' => $note,
            'date_modified' => $now,
        ]);
        $proposal->phase = $phase;
        $proposal->dateDecided = $now;
        $proposal->decidedBy = $decidedBy;
        $proposal->decisionNote = $note;
    }

    /** @return ProposedChapter[] */
    public function getChapters(int $proposalId): array
    {
        return DB::table(self::CHAPTERS)
            ->where('proposal_id', $proposalId)
            ->orderBy('seq')
            ->get()
            ->map(fn ($row) => ProposedChapter::fromRow($row))
            ->all();
    }

    /**
     * @param array<int, array{title: array, abstract?: ?array, authorName?: string, authorEmail?: string, sampleFileId?: ?int}> $chapters
     */
    public function replaceChapters(int $proposalId, array $chapters): void
    {
        $now = Core::getCurrentDate();
        DB::transaction(function () use ($proposalId, $chapters, $now) {
            DB::table(self::CHAPTERS)->where('proposal_id', $proposalId)->delete();
            foreach (array_values($chapters) as $index => $chapter) {
                DB::table(self::CHAPTERS)->insert([
                    'proposal_id' => $proposalId,
                    'seq' => $index + 1,
                    'title' => Proposal::encodeLocalized($chapter['title']),
                    'abstract' => isset($chapter['abstract']) && $chapter['abstract'] !== null
                        ? Proposal::encodeLocalized($chapter['abstract'])
                        : null,
                    'author_name' => $chapter['authorName'] ?? '',
                    'author_email' => $chapter['authorEmail'] ?? '',
                    'sample_file_id' => $chapter['sampleFileId'] ?? null,
                    'date_created' => $now,
                    'date_modified' => $now,
                ]);
            }
        });
    }

    public function attachChapterId(int $proposedChapterId, int $chapterId): void
    {
        DB::table(self::CHAPTERS)->where('proposed_chapter_id', $proposedChapterId)->update([
            'chapter_id' => $chapterId,
            'date_modified' => Core::getCurrentDate(),
        ]);
    }

    public function delete(int $proposalId): void
    {
        $bookId = (int) DB::table(self::PROPOSALS)->where('proposal_id', $proposalId)->value('submission_id');
        if ($bookId) {
            // Files live outside the transaction's reach; remove them first.
            (new VolumeFileRepository())->deleteForBook($bookId);
        }
        DB::transaction(function () use ($proposalId, $bookId) {
            if ($bookId) {
                (new VolumeSettingsRepository())->deleteForBook($bookId);
                (new MilestoneRepository())->deleteForBook($bookId);
                (new AnnouncementRepository())->deleteForBook($bookId);
            }
            DB::table(self::CHAPTERS)->where('proposal_id', $proposalId)->delete();
            DB::table(self::PROPOSALS)->where('proposal_id', $proposalId)->delete();
        });
    }
}
