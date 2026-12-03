<?php

/**
 * @file classes/volume/Timeline.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Timeline
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Where the volume stands on its timeline, and the rules a timeline
 *        must meet before it is saved.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

class Timeline
{
    public const STATE_DONE = 'done';
    public const STATE_NOW = 'now';
    public const STATE_NONE = 'none';

    /** Column sizes of ocm_volume_milestones.label and .date_text. */
    public const LABEL_MAX = 255;
    public const DATE_TEXT_MAX = 64;

    private const ERROR ='plugins.generic.ompCollectionManager.settings.timeline.error.';

    /**
     * Milestones dated before today are done; the first one dated today or
     * later is "now"; everything else, undated milestones included, is none.
     *
     * @param Milestone[] $milestones
     *
     * @return list<array{milestone: Milestone, state: string}> in seq order
     */
    public static function states(array $milestones, string $today): array
    {
        $states = [];
        $nowFound = false;
        foreach (self::sorted($milestones) as $milestone) {
            $state = self::STATE_NONE;
            if ($milestone->date !== null) {
                if ($milestone->date < $today) {
                    $state = self::STATE_DONE;
                } elseif (!$nowFound) {
                    $state = self::STATE_NOW;
                    $nowFound = true;
                }
            }
            $states[] = ['milestone' => $milestone, 'state' => $state];
        }

        return $states;
    }

    /**
     * The timeline as one chapter author sees it: an own deadline that
     * differs from the volume's replaces the date of the chapter-deadline
     * milestone, or, without one, is added as a milestone in date order.
     * The given milestones are not changed.
     *
     * @param Milestone[] $milestones
     *
     * @return list<Milestone> in seq order, renumbered
     */
    public static function personal(array $milestones, ?string $ownDeadline, string $ownLabel): array
    {
        $sorted = self::sorted($milestones);
        if ($ownDeadline === null || !self::isDate($ownDeadline)) {
            return $sorted;
        }

        $result = [];
        $found = false;
        foreach ($sorted as $milestone) {
            if ($milestone->isChapterDeadline) {
                $found = true;
                if ($milestone->date !== $ownDeadline) {
                    $own = clone $milestone;
                    $own->date = $ownDeadline;
                    $own->dateText = null;
                    $own->isOwnDeadline = true;
                    $own->volumeDate = $milestone->date;
                    $milestone = $own;
                }
            }
            $result[] = $milestone;
        }
        if ($found) {
            return $result;
        }

        // Before the first later dated milestone, else after the last dated one.
        $at = null;
        $lastDated = -1;
        foreach ($result as $i => $milestone) {
            if ($milestone->date === null) {
                continue;
            }
            if ($milestone->date > $ownDeadline) {
                $at = $i;
                break;
            }
            $lastDated = $i;
        }
        $at ??= $lastDated + 1;
        array_splice($result, $at, 0, [new Milestone(null, 0, $ownLabel, $ownDeadline, null, true, true)]);

        $renumbered = [];
        foreach ($result as $seq => $milestone) {
            if ($milestone->seq !== $seq) {
                $milestone = clone $milestone;
                $milestone->seq = $seq;
            }
            $renumbered[] = $milestone;
        }

        return $renumbered;
    }

    /** Calendar days from $today to $date: negative when $date is past. */
    public static function daysUntil(string $date, string $today): int
    {
        $diff = (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($date));

        return $diff->invert ? -$diff->days : $diff->days;
    }

    /** @param Milestone[] $milestones */
    public static function next(array $milestones, string $today): ?Milestone
    {
        foreach (self::states($milestones, $today) as $entry) {
            if ($entry['state'] === self::STATE_NOW) {
                return $entry['milestone'];
            }
        }

        return null;
    }

    /**
     * @param Milestone[] $milestones
     *
     * @return ?string locale key of the first problem, null if valid
     */
    public static function validate(array $milestones): ?string
    {
        $deadlines = 0;
        foreach ($milestones as $milestone) {
            if (trim($milestone->label) === '') {
                return self::ERROR . 'label';
            }
            if (mb_strlen($milestone->label) > self::LABEL_MAX) {
                return self::ERROR . 'labelLength';
            }
            if ($milestone->dateText !== null && mb_strlen($milestone->dateText) > self::DATE_TEXT_MAX) {
                return self::ERROR . 'dateLength';
            }
            if ($milestone->date !== null && !self::isDate($milestone->date)) {
                return self::ERROR . 'date';
            }
            if ($milestone->isChapterDeadline) {
                $deadlines++;
                if ($milestone->date === null) {
                    return self::ERROR . 'deadlineDate';
                }
            }
        }

        return $deadlines > 1 ? self::ERROR . 'twoDeadlines' : null;
    }

    /**
     * A date field accepts YYYY-MM-DD or free text.
     *
     * @return array{0: ?string, 1: ?string} [date, dateText]
     */
    public static function parseDateInput(string $input): array
    {
        $input = trim($input);
        if ($input === '') {
            return [null, null];
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $input) ? [$input, null] : [null, $input];
    }

    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * @param Milestone[] $milestones
     *
     * @return Milestone[]
     */
    private static function sorted(array $milestones): array
    {
        usort($milestones, fn (Milestone $a, Milestone $b) => $a->seq <=> $b->seq);

        return $milestones;
    }
}
