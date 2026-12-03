<?php

/**
 * @file classes/volume/VolumeAccess.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeAccess
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Who may open a volume's editor pages, and who may read its volume
 *        page through a chapter link.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\Phase;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\ProposalRepository;
use APP\plugins\generic\ompCollectionManager\classes\VolumeEditors;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use PKP\security\Role;

class VolumeAccess
{
    public const LOGIN_REQUIRED = 'loginRequired';

    /**
     * The proposal of a book in the collection phases, if the current user
     * may open its editor pages: its volume editors and press managers.
     */
    public static function manageable($request, int $bookSubmissionId): ?Proposal
    {
        $user = $request->getUser();
        $context = $request->getContext();
        if (!$user || !$context || !$bookSubmissionId) {
            return null;
        }
        $proposal = (new ProposalRepository())->getBySubmissionId($bookSubmissionId);
        $book = $proposal ? Repo::submission()->get($bookSubmissionId) : null;
        if (!$proposal || !$book || (int) $book->getData('contextId') !== (int) $context->getId() || !Phase::isCollectionPhase($proposal->phase)) {
            return null;
        }
        if ($user->hasRole([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN], $context->getId())) {
            return $proposal;
        }

        return (new VolumeEditors())->isVolumeEditor((int) $user->getId(), $bookSubmissionId) ? $proposal : null;
    }

    /**
     * Resolve a chapter link for the volume page. Reading about the volume
     * is not a response to the invitation: nothing is marked as opened.
     *
     * @return array{0: ?Proposal, 1: ?ChapterRow, 2: ?ChapterUser, 3: ?string} the last entry is
     *         an error: a locale key below plugins.generic.ompCollectionManager., or LOGIN_REQUIRED
     */
    public static function byLinkKey($request, string $key): array
    {
        $chapterUser = $key !== '' ? (new ChapterUserRepository())->getByLinkKey($key) : null;
        $row = $chapterUser ? (new VolumeOverview())->forChapter($chapterUser->chapterId) : null;
        $proposalId = $row ? \Illuminate\Support\Facades\DB::table('ocm_proposed_chapters')->where('chapter_id', $row->chapterId)->value('proposal_id') : null;
        $proposal = $proposalId ? (new ProposalRepository())->getById((int) $proposalId) : null;
        $book = $proposal ? Repo::submission()->get($proposal->submissionId) : null;
        $context = $request->getContext();
        if (!$proposal || !$book || !$context || (int) $book->getData('contextId') !== (int) $context->getId() || !Phase::isCollectionPhase($proposal->phase)) {
            return [null, null, null, 'chapter.link.invalid'];
        }
        if ($row->column() === ChapterRow::COLUMN_CLOSED) {
            return [null, null, null, 'chapter.closed'];
        }
        if ($chapterUser->isRegistered()) {
            $user = $request->getUser();
            if (!$user || (int) $user->getId() !== (int) $chapterUser->userId) {
                return [null, null, null, self::LOGIN_REQUIRED];
            }
        }

        return [$proposal, $row, $chapterUser, null];
    }
}
