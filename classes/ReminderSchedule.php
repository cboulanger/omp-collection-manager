<?php

/**
 * @file classes/ReminderSchedule.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ReminderSchedule
 * @ingroup plugins_generic_ompCollectionManager
 * @brief When a chapter's authors are reminded of the deadline: once
 *        DAYS_BEFORE days before it, then after it every OVERDUE_INTERVAL
 *        days, at most OVERDUE_MAX times. Dates are Y-m-d; stored
 *        datetimes are compared by their date.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class ReminderSchedule
{
    public const REMINDER = 'reminder';
    public const OVERDUE = 'overdue';

    public const DAYS_BEFORE = 14;
    public const OVERDUE_INTERVAL = 14;
    public const OVERDUE_MAX = 3;
    /** Days after an author's invitation before they get any reminder. */
    public const INVITATION_GRACE = 7;

    /** The reminder due today, or null. */
    public static function due(ChapterState $state, ?string $deadline, string $today): ?string
    {
        $next = self::next($state, $deadline, $today);

        return $next !== null && $next['date'] <= $today ? $next['kind'] : null;
    }

    /**
     * The next reminder and the day it goes out (today if it is due), or
     * null when none will be sent.
     *
     * @return array{kind: string, date: string}|null
     */
    public static function next(ChapterState $state, ?string $deadline, string $today): ?array
    {
        if (!$deadline || !$state->wantsReminders()) {
            return null;
        }
        if ($deadline >= $today) {
            if ($state->reminderSent === null) {
                return ['kind' => self::REMINDER, 'date' => max($today, self::addDays($deadline, -self::DAYS_BEFORE))];
            }

            return ['kind' => self::OVERDUE, 'date' => self::addDays($deadline, 1)];
        }
        if ($state->overdueCount >= self::OVERDUE_MAX) {
            return null;
        }
        $earliest = $state->lastOverdue === null
            ? $today
            : self::addDays(substr($state->lastOverdue, 0, 10), self::OVERDUE_INTERVAL);

        return ['kind' => self::OVERDUE, 'date' => max($today, $earliest)];
    }

    /** Whether an author's invitation (a datetime) is old enough for reminders. */
    public static function invitedLongEnough(string $invitedAt, string $today): bool
    {
        return self::addDays(substr($invitedAt, 0, 10), self::INVITATION_GRACE) <= $today;
    }

    /**
     * The first day any of the authors can be reminded, from the dates
     * their invitations were sent; null if nobody was invited.
     *
     * @param string[] $invitedAts datetimes
     */
    public static function firstEligibleDay(array $invitedAts): ?string
    {
        if (!$invitedAts) {
            return null;
        }

        return self::addDays(substr(min($invitedAts), 0, 10), self::INVITATION_GRACE);
    }

    private static function addDays(string $date, int $days): string
    {
        return date('Y-m-d', strtotime($date . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
    }
}
