<?php

/**
 * @file classes/VolumeAdopter.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeAdopter
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Brings an edited volume that was set up in OMP before the plugin
 *        (chapters and chapter authors entered on the book) into the
 *        collection pipeline.
 *
 * The result is the state an accepted proposal has right after
 * ProposalWorkflow::accept(): a proposal in the collection phase, one
 * proposed chapter per existing chapter, a contribution state (invited) per
 * chapter and one one-click link per chapter author. Existing chapters,
 * authors and files are not changed. No email is sent: the volume editors
 * invite the authors from the chapters board.
 *
 * Every step skips what already exists, so the adoption can be repeated, for
 * example after chapters or chapter authors were added to the book.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PKP\core\Core;
use PKP\db\DAORegistry;

class VolumeAdopter
{
    public const DECISION_NOTE = 'Adopted from an existing edited volume.';

    protected ProposalRepository $proposals;
    protected ChapterStateRepository $states;
    protected ChapterUserRepository $chapterUsers;

    /** @var string[] what the last adopt() did or would do */
    protected array $report = [];

    public function __construct()
    {
        $this->proposals = new ProposalRepository();
        $this->states = new ChapterStateRepository();
        $this->chapterUsers = new ChapterUserRepository();
    }

    /**
     * @param int $decidedBy user recorded as having accepted the proposal
     * @param ?string $deadline chapter deadline (Y-m-d) for chapters without one
     * @param bool $dryRun roll everything back at the end
     *
     * @return string[] report lines
     */
    public function adopt(int $submissionId, int $decidedBy, ?string $deadline = null, bool $dryRun = false): array
    {
        $this->report = [];
        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            throw new InvalidArgumentException("Submission {$submissionId} does not exist");
        }
        if ((int) $submission->getData('workType') !== Submission::WORK_TYPE_EDITED_VOLUME) {
            throw new InvalidArgumentException("Submission {$submissionId} is not an edited volume");
        }
        if ((new ChapterSubmissionRepository())->getBySubmissionId($submissionId)) {
            throw new InvalidArgumentException("Submission {$submissionId} is a chapter submission");
        }
        if (!Repo::user()->get($decidedBy, true)) {
            throw new InvalidArgumentException("User {$decidedBy} does not exist");
        }
        if ($deadline !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline)) {
            throw new InvalidArgumentException("Deadline must be YYYY-MM-DD, got {$deadline}");
        }
        $publication = $submission->getCurrentPublication();
        $chapters = DAORegistry::getDAO('ChapterDAO')->getByPublicationId($publication->getId())->toArray();
        if (!$chapters) {
            throw new InvalidArgumentException("Submission {$submissionId} has no chapters");
        }

        DB::beginTransaction();
        try {
            $proposal = $this->proposal($submission, $publication, $decidedBy, $deadline);
            $this->chapters($proposal, $chapters, $deadline);
            $this->reportUnassignedContributors($publication, $chapters);
            $this->reportVolumeEditors($submissionId);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if ($dryRun) {
            $this->report[] = 'Dry run: nothing was saved.';
        }
        return $this->report;
    }

    protected function proposal(Submission $submission, $publication, int $decidedBy, ?string $deadline): Proposal
    {
        $existing = $this->proposals->getBySubmissionId($submission->getId());
        if ($existing) {
            if (!Phase::isCollectionPhase($existing->phase)) {
                throw new InvalidArgumentException(
                    "Submission {$submission->getId()} already has a proposal in phase {$existing->phase}; decide it on the proposals page instead"
                );
            }
            $this->report[] = "Proposal {$existing->id} exists (phase {$existing->phase}), kept.";
            return $existing;
        }

        $concept = array_filter((array) $publication->getData('abstract'), fn ($value) => (string) $value !== '');
        $proposal = $this->proposals->create($submission->getId(), $concept, null, $deadline);
        DB::table('ocm_proposals')->where('proposal_id', $proposal->id)->update([
            'date_submitted' => $submission->getData('dateSubmitted') ?: Core::getCurrentDate(),
        ]);
        $this->proposals->recordDecision($proposal, $decidedBy, self::DECISION_NOTE, Phase::COLLECTION);
        $this->report[] = "Proposal {$proposal->id} created in phase collection"
            . ($deadline ? ", default deadline {$deadline}" : ', no default deadline') . '.';

        return $proposal;
    }

    /**
     * @param \APP\monograph\Chapter[] $chapters
     */
    protected function chapters(Proposal $proposal, array $chapters, ?string $deadline): void
    {
        $proposed = [];
        foreach ($this->proposals->getChapters($proposal->id) as $row) {
            if ($row->chapterId) {
                $proposed[$row->chapterId] = $row;
            }
        }
        $nextSeq = count($this->proposals->getChapters($proposal->id));

        foreach ($chapters as $chapter) {
            $chapterId = (int) $chapter->getId();
            $title = $this->localizedTitle($chapter);
            $authors = $this->chapterAuthors($chapterId);
            $label = sprintf('Chapter %d "%s"', $chapter->getSequence(), $this->shorten((string) reset($title)));

            if (!isset($proposed[$chapterId])) {
                $first = $authors[0] ?? null;
                DB::table('ocm_proposed_chapters')->insert([
                    'proposal_id' => $proposal->id,
                    'seq' => ++$nextSeq,
                    'title' => Proposal::encodeLocalized($title),
                    'abstract' => $this->localizedAbstract($chapter),
                    'author_name' => $first ? (string) $first->getFullName(false) : '',
                    'author_email' => $first ? (string) $first->getEmail() : '',
                    'chapter_id' => $chapterId,
                    'date_created' => Core::getCurrentDate(),
                    'date_modified' => Core::getCurrentDate(),
                ]);
            }

            if (!$this->states->getByChapterId($chapterId)) {
                $this->states->create($chapterId, $deadline);
            }

            if (!$authors) {
                $this->report[] = "{$label}: no chapter author, no link created.";
                continue;
            }
            $names = [];
            foreach ($authors as $author) {
                $chapterUser = $this->chapterUsers->create($chapterId, (int) $author->getId());
                $user = $author->getEmail() ? Repo::user()->getByEmail((string) $author->getEmail(), true) : null;
                if ($user && !$chapterUser->isRegistered()) {
                    $this->chapterUsers->attachUser($chapterUser, (int) $user->getId());
                }
                $names[] = $author->getFullName(false) . ($user ? " (account {$user->getUsername()})" : '');
            }
            $this->report[] = "{$label}: " . implode(', ', $names) . '.';
        }
    }

    /**
     * @return \PKP\author\Author[] chapter authors in chapter order
     */
    protected function chapterAuthors(int $chapterId): array
    {
        return DB::table('submission_chapter_authors')
            ->where('chapter_id', $chapterId)
            ->orderBy('seq')
            ->pluck('author_id')
            ->map(fn ($id) => Repo::author()->get((int) $id))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Contributors of the book who are neither an editor nor on any chapter
     * get no link; the volume editors should know.
     *
     * @param \APP\monograph\Chapter[] $chapters
     */
    protected function reportUnassignedContributors($publication, array $chapters): void
    {
        $onChapter = DB::table('submission_chapter_authors')
            ->whereIn('chapter_id', array_map(fn ($c) => (int) $c->getId(), $chapters))
            ->pluck('author_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        foreach ($publication->getData('authors') ?? [] as $contributor) {
            if (in_array((int) $contributor->getId(), $onChapter, true)
                || (method_exists($contributor, 'getIsEditor') && $contributor->getIsEditor())) {
                continue;
            }
            $this->report[] = sprintf(
                'Not on any chapter, no link: %s <%s>.',
                $contributor->getFullName(false),
                $contributor->getEmail()
            );
        }
    }

    protected function reportVolumeEditors(int $submissionId): void
    {
        $volumeEditors = new VolumeEditors();
        $volumeEditors->sync($submissionId);
        $names = array_map(
            fn (int $userId) => (string) Repo::user()->get($userId, true)?->getUsername(),
            $volumeEditors->forBook($submissionId)
        );
        $this->report[] = $names
            ? 'Volume editors: ' . implode(', ', $names) . '.'
            : 'No volume editor found: give a contributor with an account the Editor role.';
    }

    protected function localizedTitle($chapter): array
    {
        $title = array_filter((array) $chapter->getData('title'), fn ($value) => (string) $value !== '');
        if (!$title) {
            throw new InvalidArgumentException("Chapter {$chapter->getId()} has no title");
        }
        return $title;
    }

    protected function localizedAbstract($chapter): ?string
    {
        $abstract = array_filter((array) $chapter->getData('abstract'), fn ($value) => (string) $value !== '');
        return $abstract ? Proposal::encodeLocalized($abstract) : null;
    }

    protected function shorten(string $text): string
    {
        return mb_strlen($text) > 50 ? mb_substr($text, 0, 49) . '…' : $text;
    }
}
