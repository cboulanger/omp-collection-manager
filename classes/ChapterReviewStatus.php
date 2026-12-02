<?php

/**
 * @file classes/ChapterReviewStatus.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterReviewStatus
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Review track of a chapter, read from its chapter submission. Nothing
 *        here is stored by the plugin: core keeps the stage, the round status
 *        and the decisions.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\submission\Submission;
use PKP\db\DAORegistry;
use PKP\submission\reviewRound\ReviewRound;

class ChapterReviewStatus
{
    /** No chapter submission yet (first version not delivered). */
    public const NONE = 'none';
    /** Delivered; the editors have not sent it to a review stage yet. */
    public const AWAITING_EDITOR = 'awaiting_editor';
    public const PENDING_REVIEWERS = 'pending_reviewers';
    public const PENDING_REVIEWS = 'pending_reviews';
    public const REVIEWS_OVERDUE = 'reviews_overdue';
    public const REVIEWS_READY = 'reviews_ready';
    /** All reviews are in and confirmed; the editors have to decide. */
    public const AWAITING_DECISION = 'awaiting_decision';
    public const REVISIONS_REQUESTED = 'revisions_requested';
    public const REVISIONS_SUBMITTED = 'revisions_submitted';
    public const RESUBMIT = 'resubmit';
    public const RESUBMIT_SUBMITTED = 'resubmit_submitted';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    /** States in which the author has to act. */
    public const AUTHOR_TURN = [self::REVISIONS_REQUESTED, self::RESUBMIT];

    public string $status = self::NONE;
    public ?int $stageId = null;
    public ?int $round = null;
    public ?int $reviewRoundId = null;
    public int $reviewsAssigned = 0;
    public int $reviewsCompleted = 0;
    public int $reviewsAccepted = 0;

    public static function forSubmission(?Submission $submission): self
    {
        $result = new self();
        if (!$submission) {
            return $result;
        }

        $result->stageId = (int) $submission->getData('stageId');

        if ((int) $submission->getData('status') === Submission::STATUS_DECLINED) {
            $result->status = self::DECLINED;
            return $result;
        }
        if ($result->stageId >= WORKFLOW_STAGE_ID_EDITING) {
            $result->status = self::ACCEPTED;
            return $result;
        }
        if ($result->stageId === WORKFLOW_STAGE_ID_SUBMISSION) {
            $result->status = self::AWAITING_EDITOR;
            return $result;
        }

        /** @var \PKP\submission\reviewRound\ReviewRoundDAO $dao */
        $dao = DAORegistry::getDAO('ReviewRoundDAO');
        $reviewRound = $dao->getLastReviewRoundBySubmissionId($submission->getId(), $result->stageId);
        if (!$reviewRound) {
            $result->status = self::PENDING_REVIEWERS;
            return $result;
        }
        $result->round = (int) $reviewRound->getRound();
        $result->reviewRoundId = (int) $reviewRound->getId();

        foreach (\APP\facades\Repo::reviewAssignment()->getCollector()
            ->filterByReviewRoundIds([$reviewRound->getId()])
            ->getMany() as $assignment) {
            if ($assignment->getDeclined() || $assignment->getCancelled()) {
                continue;
            }
            $result->reviewsAssigned++;
            if ($assignment->getDateCompleted()) {
                $result->reviewsCompleted++;
            } elseif ($assignment->getDateConfirmed()) {
                $result->reviewsAccepted++;
            }
        }

        $result->status = match ((int) $reviewRound->getStatus()) {
            ReviewRound::REVIEW_ROUND_STATUS_PENDING_REVIEWERS => self::PENDING_REVIEWERS,
            ReviewRound::REVIEW_ROUND_STATUS_PENDING_REVIEWS => self::PENDING_REVIEWS,
            ReviewRound::REVIEW_ROUND_STATUS_REVIEWS_OVERDUE => self::REVIEWS_OVERDUE,
            ReviewRound::REVIEW_ROUND_STATUS_REVIEWS_READY => self::REVIEWS_READY,
            ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_REQUESTED => self::REVISIONS_REQUESTED,
            ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_SUBMITTED => self::REVISIONS_SUBMITTED,
            ReviewRound::REVIEW_ROUND_STATUS_RESUBMIT_FOR_REVIEW => self::RESUBMIT,
            ReviewRound::REVIEW_ROUND_STATUS_RESUBMIT_FOR_REVIEW_SUBMITTED => self::RESUBMIT_SUBMITTED,
            ReviewRound::REVIEW_ROUND_STATUS_ACCEPTED => self::ACCEPTED,
            ReviewRound::REVIEW_ROUND_STATUS_DECLINED => self::DECLINED,
            default => self::AWAITING_DECISION,
        };

        return $result;
    }

    /** True once the editors have taken a decision that shares reviews with the author. */
    public function reviewsShared(): bool
    {
        return in_array($this->status, [
            self::REVISIONS_REQUESTED,
            self::REVISIONS_SUBMITTED,
            self::RESUBMIT,
            self::RESUBMIT_SUBMITTED,
            self::ACCEPTED,
            self::DECLINED,
        ], true);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [self::ACCEPTED, self::DECLINED], true);
    }

    public function stageKey(): ?string
    {
        return match ($this->stageId) {
            WORKFLOW_STAGE_ID_INTERNAL_REVIEW => 'internal',
            WORKFLOW_STAGE_ID_EXTERNAL_REVIEW => 'external',
            default => null,
        };
    }
}
