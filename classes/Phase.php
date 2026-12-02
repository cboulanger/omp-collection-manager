<?php

/**
 * @file classes/Phase.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Phase
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Phases of the proposal pipeline and the transitions allowed between them.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use InvalidArgumentException;

class Phase
{
    public const PROPOSAL = 'proposal';
    public const REVIEW = 'review';
    public const DECISION = 'decision';
    public const DECLINED = 'declined';
    public const COLLECTION = 'collection';
    /** Every chapter is accepted or closed and the accepted files are in the book. */
    public const COMPLETE = 'complete';

    private const TRANSITIONS = [
        self::PROPOSAL => [self::REVIEW, self::DECISION],
        self::REVIEW => [self::DECISION],
        self::DECISION => [self::COLLECTION, self::DECLINED, self::PROPOSAL],
        self::DECLINED => [],
        self::COLLECTION => [self::COMPLETE],
        self::COMPLETE => [],
    ];

    /** Phases in which the press can still accept or decline the proposal. */
    public const UNDECIDED = [self::PROPOSAL, self::REVIEW, self::DECISION];

    public static function all(): array
    {
        return array_keys(self::TRANSITIONS);
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function isUndecided(string $phase): bool
    {
        return in_array($phase, self::UNDECIDED, true);
    }

    public static function assertTransition(string $from, string $to): void
    {
        if (!self::canTransition($from, $to)) {
            throw new InvalidArgumentException("Cannot move a proposal from {$from} to {$to}.");
        }
    }

    public static function isCollectionPhase(string $phase): bool
    {
        return in_array($phase, [self::COLLECTION, self::COMPLETE], true);
    }
}
