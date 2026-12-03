<?php

/**
 * @file classes/Correspondents.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Correspondents
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The people who share a book's correspondence with its chapter
 *        authors, and the rule that turns them into Cc and Reply-To.
 *
 * The candidates are the book's editors: the contributors of its current
 * publication with the Editor role, whether or not they have an account (if
 * there are none, the volume editors found by VolumeEditors). Series editors
 * and press managers are not candidates: the list is about the day-to-day
 * work with the chapter authors.
 *
 * The list is the book setting `correspondents`: no value means all the
 * book's editors, `none` means nobody, otherwise e-mail addresses (user IDs
 * stored by earlier versions still count). At send time only people who are
 * still candidates count.
 * Individually sent emails to an author Cc everyone on the list except the
 * sender; every email to an author has the list and the sender as
 * Reply-To. The From address is never touched.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeSettingsRepository;

class Correspondents
{
    public const SETTING = 'correspondents';
    public const NONE = 'none';

    /**
     * @return array<int|string>|null null when not set (all editors), [] for
     *         nobody, otherwise lower-cased e-mail addresses and user IDs
     */
    public static function parse(?string $stored): ?array
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return null;
        }
        if ($stored === self::NONE) {
            return [];
        }
        $entries = [];
        foreach (explode(',', $stored) as $part) {
            $part = strtolower(trim($part));
            $entry = match (true) {
                ctype_digit($part) && (int) $part > 0 => (int) $part,
                (bool) filter_var($part, FILTER_VALIDATE_EMAIL) => $part,
                default => null,
            };
            if ($entry !== null && !in_array($entry, $entries, true)) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @param array{email:string,userId:?int} $person
     * @param array<int|string>|null $stored as parse() returns it
     */
    public static function isSelected(array $person, ?array $stored): bool
    {
        if ($stored === null) {
            return true;
        }

        return in_array(strtolower(trim($person['email'])), $stored, true)
            || ($person['userId'] !== null && in_array($person['userId'], $stored, true));
    }

    /**
     * @param array<array{email:string,name:string}> $list
     * @param array{email:string,name:string}|null $sender
     * @param string[] $toEmails
     *
     * @return array{cc: array<array{email:string,name:string}>, replyTo: array<array{email:string,name:string}>}
     */
    public static function addresses(array $list, ?array $sender, array $toEmails, bool $withCc): array
    {
        $key = fn (string $email) => strtolower(trim($email));
        $to = array_map($key, $toEmails);
        $senderKey = $sender ? $key($sender['email']) : null;

        $members = [];
        foreach ($list as $person) {
            $k = $key($person['email']);
            if ($k !== '' && !isset($members[$k])) {
                $members[$k] = $person;
            }
        }
        if (!$members) {
            return ['cc' => [], 'replyTo' => []];
        }

        $cc = [];
        if ($withCc) {
            foreach ($members as $k => $person) {
                if ($k !== $senderKey && !in_array($k, $to, true)) {
                    $cc[] = $person;
                }
            }
        }
        $replyTo = $members;
        if ($sender && $senderKey !== '' && !isset($replyTo[$senderKey])) {
            $replyTo[$senderKey] = $sender;
        }

        return ['cc' => $cc, 'replyTo' => array_values($replyTo)];
    }

    /**
     * The candidate who wrote an email, by its From address. An email from
     * the press address (jobs, ORCID, reminders) has no such sender.
     *
     * @param string[] $fromEmails
     * @param array<array{email:string,name:string}> $candidates
     */
    public static function senderByFrom(array $fromEmails, array $candidates): ?array
    {
        $from = array_map(fn (string $e) => strtolower(trim($e)), $fromEmails);
        foreach ($candidates as $candidate) {
            if (in_array(strtolower(trim($candidate['email'])), $from, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The effective list: stored or default, kept to current candidates.
     *
     * @return array<array{email:string,name:string}>
     */
    public function forBook(int $bookId): array
    {
        return array_values(array_map(
            fn (array $c) => ['email' => $c['email'], 'name' => $c['name']],
            array_filter($this->candidates($bookId), fn (array $c) => $c['selected'])
        ));
    }

    /**
     * The book's editors, for the settings page.
     *
     * @return array<array{email:string,name:string,userId:?int,selected:bool}>
     */
    public function candidates(int $bookId): array
    {
        $people = [];
        $add = function (string $email, string $name, ?int $userId) use (&$people) {
            $key = strtolower(trim($email));
            if ($key !== '' && !isset($people[$key])) {
                $people[$key] = ['email' => trim($email), 'name' => trim($name) ?: trim($email), 'userId' => $userId];
            }
        };

        $book = Repo::submission()->get($bookId);
        foreach ($book?->getCurrentPublication()?->getData('authors') ?? [] as $contributor) {
            $email = trim((string) $contributor->getEmail());
            if ($email === '' || !method_exists($contributor, 'getIsEditor') || !$contributor->getIsEditor()) {
                continue;
            }
            $user = Repo::user()->getByEmail($email, true);
            if ($user?->getDisabled()) {
                continue;
            }
            $add($email, (string) $contributor->getFullName(), $user ? (int) $user->getId() : null);
        }
        if (!$people) {
            foreach ((new VolumeEditors())->forBook($bookId) as $userId) {
                $user = Repo::user()->get((int) $userId);
                if ($user && !$user->getDisabled()) {
                    $add((string) $user->getEmail(), (string) $user->getFullName(), (int) $user->getId());
                }
            }
        }

        $stored = self::parse((new VolumeSettingsRepository())->get($bookId, self::SETTING));
        foreach ($people as &$person) {
            $person['selected'] = self::isSelected($person, $stored);
        }

        return array_values($people);
    }
}
