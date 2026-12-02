<?php

/**
 * @file classes/ChapterSubmissionSpawner.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterSubmissionSpawner
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Creates the hidden chapter submission when a chapter author uploads
 *        the first version (issue #3, decision 1).
 *
 * The chapter submission is an ordinary OMP submission in the submission
 * stage: the chapter author is its author, the book's editors are its editors
 * (full editors, not recommendOnly; decision 4) and the uploaded file is its
 * manuscript. From there the editors use core's internal and external review
 * stages (decision 2). Nothing is emailed here: Repo::submission()->submit()
 * is deliberately not called, because it acknowledges the submission to the
 * author automatically (R2).
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\monograph\Chapter;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use PKP\submissionFile\SubmissionFile;
use PKP\userGroup\UserGroup;

class ChapterSubmissionSpawner
{
    protected ChapterSubmissionRepository $chapterSubmissions;
    protected ChapterStateRepository $states;

    public function __construct()
    {
        $this->chapterSubmissions = new ChapterSubmissionRepository();
        $this->states = new ChapterStateRepository();
    }

    /**
     * @param string $filePath Local path of the uploaded file
     * @param string $fileName Name shown in OMP, e.g. the original file name
     *
     * @return int ID of the chapter submission
     */
    public function spawn(ChapterUser $chapterUser, string $filePath, string $fileName, ?int $uploaderUserId = null): int
    {
        if ($existing = $this->chapterSubmissions->getByChapterId($chapterUser->chapterId)) {
            throw new InvalidArgumentException("Chapter {$chapterUser->chapterId} already has submission {$existing->submission_id}");
        }

        /** @var \APP\monograph\ChapterDAO $chapterDao */
        $chapterDao = DAORegistry::getDAO('ChapterDAO');
        $chapter = $chapterDao->getChapter($chapterUser->chapterId);
        if (!$chapter) {
            throw new InvalidArgumentException("Chapter {$chapterUser->chapterId} does not exist");
        }
        $bookPublication = Repo::publication()->get((int) $chapter->getData('publicationId'));
        $book = Repo::submission()->get((int) $bookPublication->getData('submissionId'));
        $context = Application::getContextDAO()->getById((int) $book->getData('contextId'));
        $bookAuthor = Repo::author()->get($chapterUser->authorId);
        if (!$bookAuthor) {
            throw new InvalidArgumentException("Author {$chapterUser->authorId} does not exist");
        }

        return DB::transaction(function () use ($chapterUser, $chapter, $book, $bookPublication, $context, $bookAuthor, $filePath, $fileName, $uploaderUserId) {
            $submissionId = $this->createSubmission($chapter, $book, $bookPublication, $context);
            $this->copyAuthor($submissionId, $bookAuthor);
            $this->assignParticipants($submissionId, $book, $chapterUser);
            $this->addManuscript($submissionId, $context, $chapter, $filePath, $fileName, $uploaderUserId ?? $chapterUser->userId);

            $this->chapterSubmissions->add($chapter->getId(), $submissionId, $book->getId());
            $state = $this->states->getByChapterId($chapter->getId());
            if ($state) {
                $this->states->setContribution($state, ChapterState::DELIVERED);
            }

            return $submissionId;
        });
    }

    protected function createSubmission(Chapter $chapter, Submission $book, $bookPublication, $context): int
    {
        $locale = (string) $book->getData('locale');
        $submission = Repo::submission()->newDataObject([
            'contextId' => $context->getId(),
            'locale' => $locale,
            'stageId' => WORKFLOW_STAGE_ID_SUBMISSION,
            'workType' => Submission::WORK_TYPE_AUTHORED_WORK,
            'submissionProgress' => '',
            'status' => Submission::STATUS_QUEUED,
            'dateSubmitted' => Core::getCurrentDate(),
        ]);

        $bookTitles = (array) $bookPublication->getData('title');
        $subtitles = [];
        foreach ($bookTitles as $titleLocale => $bookTitle) {
            $subtitles[$titleLocale] = __('plugins.generic.ompCollectionManager.chapterSubmission.subtitle', [
                'number' => (int) $chapter->getSequence(),
                'bookTitle' => strip_tags((string) $bookTitle),
            ], $titleLocale);
        }

        $publication = Repo::publication()->newDataObject([
            'title' => array_filter((array) $chapter->getData('title')),
            'subtitle' => $subtitles,
            'abstract' => array_filter((array) $chapter->getData('abstract')),
            'locale' => $locale,
            'version' => 1,
        ]);

        return Repo::submission()->add($submission, $publication, $context);
    }

    protected function copyAuthor(int $submissionId, $bookAuthor): void
    {
        $submission = Repo::submission()->get($submissionId);
        $publicationId = (int) $submission->getData('currentPublicationId');

        $data = $bookAuthor->_data;
        unset($data['id'], $data['affiliations']);
        $author = Repo::author()->newDataObject($data);
        $author->setData('publicationId', $publicationId);
        $author->setData('seq', 0);
        $authorId = Repo::author()->add($author);

        Repo::publication()->edit(Repo::publication()->get($publicationId), ['primaryContactId' => $authorId]);
    }

    /**
     * The chapter author becomes the submission's author; every manager or
     * editor assigned to the book becomes a full editor of the chapter.
     */
    protected function assignParticipants(int $submissionId, Submission $book, ChapterUser $chapterUser): void
    {
        if ($chapterUser->userId) {
            Repo::stageAssignment()->build($submissionId, $this->authorGroupId((int) $book->getData('contextId')), $chapterUser->userId);
        }

        $editors = StageAssignment::withSubmissionIds([$book->getId()])
            ->withRoleIds([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR])
            ->get();
        foreach ($editors as $assignment) {
            Repo::stageAssignment()->build($submissionId, (int) $assignment->userGroupId, (int) $assignment->userId, false, true);
        }
    }

    protected function addManuscript(int $submissionId, $context, Chapter $chapter, string $filePath, string $fileName, ?int $uploaderUserId): int
    {
        $extension = pathinfo($fileName, PATHINFO_EXTENSION) ?: 'pdf';
        $dir = Repo::submissionFile()->getSubmissionDir($context->getId(), $submissionId);
        $fileId = app()->get('file')->add($filePath, $dir . '/' . uniqid() . '.' . $extension);

        $genre = DB::table('genres')
            ->where('context_id', $context->getId())
            ->where('entry_key', 'CHAPTER')
            ->first();

        return Repo::submissionFile()->add(Repo::submissionFile()->newDataObject([
            'submissionId' => $submissionId,
            'fileId' => $fileId,
            'fileStage' => SubmissionFile::SUBMISSION_FILE_SUBMISSION,
            'genreId' => $genre?->genre_id,
            'name' => [(string) Repo::submission()->get($submissionId)->getData('locale') => $fileName],
            'uploaderUserId' => $uploaderUserId,
            'viewable' => false,
        ]));
    }

    protected function authorGroupId(int $contextId): int
    {
        return (int) UserGroup::withContextIds([$contextId])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->orderById()
            ->first()
            ->userGroupId;
    }
}
