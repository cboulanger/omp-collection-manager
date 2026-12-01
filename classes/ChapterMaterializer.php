<?php

/**
 * @file classes/ChapterMaterializer.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterMaterializer
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Turns the proposed chapters of an accepted proposal into real
 *        submission chapters, chapter authors and per-chapter collection state.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\monograph\Chapter;
use Exception;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PKP\db\DAORegistry;

class ChapterMaterializer
{
    protected ProposalRepository $proposals;
    protected ChapterStateRepository $states;
    protected ChapterUserRepository $chapterUsers;

    public function __construct()
    {
        $this->proposals = new ProposalRepository();
        $this->states = new ChapterStateRepository();
        $this->chapterUsers = new ChapterUserRepository();
    }

    /**
     * @return int[] The IDs of the materialized chapters, in proposal order.
     */
    public function materialize(Proposal $proposal): array
    {
        $submission = Repo::submission()->get($proposal->submissionId);
        if (!$submission) {
            throw new InvalidArgumentException("Submission {$proposal->submissionId} does not exist");
        }

        $publication = $submission->getCurrentPublication();
        if (!$publication) {
            throw new InvalidArgumentException("Submission {$proposal->submissionId} has no current publication");
        }

        $context = Application::getContextDAO()->getById($submission->getData('contextId'));
        if (!$context) {
            throw new InvalidArgumentException("Context of submission {$proposal->submissionId} does not exist");
        }

        $locale = $submission->getData('locale');
        $chapterIds = [];

        DB::transaction(function () use ($proposal, $submission, $publication, $context, $locale, &$chapterIds) {
            $seq = 0;
            foreach ($this->proposals->getChapters($proposal->id) as $proposed) {
                $seq++;
                if ($proposed->chapterId) {
                    $chapterIds[] = $proposed->chapterId;
                    continue;
                }

                $chapter = $this->createChapter($publication->getId(), $proposed, $seq, $locale);
                $author = $this->resolveAuthor($proposed, $submission, $publication->getId(), $context, $locale);

                Repo::author()->dao->insertChapterAuthor($author->getId(), $chapter->getId(), true, 1);

                $chapterUser = $this->chapterUsers->create($chapter->getId(), $author->getId());
                if ($author->getData('userId')) {
                    $this->chapterUsers->attachUser($chapterUser, (int) $author->getData('userId'));
                }

                $this->states->create($chapter->getId(), $proposal->deadlineDefault);
                $this->proposals->attachChapterId($proposed->id, $chapter->getId());

                $chapterIds[] = $chapter->getId();
            }
        });

        return $chapterIds;
    }

    protected function createChapter(int $publicationId, ProposedChapter $proposed, int $seq, string $locale): Chapter
    {
        /** @var \APP\monograph\ChapterDAO $chapterDao */
        $chapterDao = DAORegistry::getDAO('ChapterDAO');
        $chapter = $chapterDao->newDataObject();
        $chapter->setData('publicationId', $publicationId);
        $chapter->setSequence($seq);
        if (!$proposed->title) {
            throw new InvalidArgumentException("Proposed chapter {$proposed->id} has no title");
        }
        // Titles and abstracts are stored one row per locale. Passing the whole
        // localized array would store it as a single JSON blob, which breaks
        // Chapter::getLocalizedTitle().
        foreach ($proposed->title as $titleLocale => $title) {
            $chapter->setTitle((string) $title, (string) $titleLocale);
        }
        foreach ($proposed->abstract ?? [] as $abstractLocale => $abstract) {
            $chapter->setAbstract((string) $abstract, (string) $abstractLocale);
        }
        $chapterDao->insertChapter($chapter);

        return $chapter;
    }

    protected function resolveAuthor(
        ProposedChapter $proposed,
        $submission,
        int $publicationId,
        $context,
        string $locale
    ) {
        $user = $proposed->authorEmail
            ? Repo::user()->getByEmail($proposed->authorEmail, true)
            : null;

        if ($user) {
            $author = Repo::author()->newAuthorFromUser($user, $submission, $context);
            $author->setData('publicationId', $publicationId);
            $author->setData('seq', 1);
            $author->setData('userId', $user->getId());
            Repo::author()->add($author);

            return $author;
        }

        [$givenName, $familyName] = $this->splitName($proposed->authorName);
        $author = Repo::author()->newDataObject();
        $author->setData('publicationId', $publicationId);
        $author->setData('seq', 1);
        $author->setGivenName($givenName, $locale);
        $author->setFamilyName($familyName, $locale);
        $author->setEmail($proposed->authorEmail);
        $author->setIncludeInBrowse(true);
        Repo::author()->add($author);

        return $author;
    }

    protected function splitName(string $name): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['', ''];
        }
        $parts = preg_split('/\s+/', $name, 2);

        return count($parts) === 2 ? [$parts[0], $parts[1]] : ['', $parts[0]];
    }
}
