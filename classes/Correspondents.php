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
 * The list is the book setting `correspondents`: no value means the book's
 * volume editors, `none` means nobody, otherwise user IDs. At send time only
 * users who are still a volume editor of the book or a press manager count.
 * Individually sent emails to an author Cc everyone on the list except the
 * sender; every email to an author has the list and the sender as
 * Reply-To. The From address is never touched.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeSettingsRepository;
use PKP\security\Role;

class Correspondents
{
    public const SETTING = 'correspondents';
    public const NONE = 'none';

    public const ROLE_VOLUME_EDITOR = 'volumeEditor';
    public const ROLE_MANAGER = 'manager';

    /**
     * @return int[]|null null when not set (the volume editors), [] for nobody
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
        $ids = [];
        foreach (explode(',', $stored) as $part) {
            $part = trim($part);
            if (ctype_digit($part) && (int) $part > 0 && !in_array((int) $part, $ids, true)) {
                $ids[] = (int) $part;
            }
        }

        return $ids;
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
     * @param array<array{id:int,email:string,name:string}> $candidates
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

    /** @param int[] $candidateIds */
    public static function senderQualifies(?int $senderId, array $candidateIds): bool
    {
        return $senderId !== null && in_array($senderId, $candidateIds, true);
    }

    /**
     * The effective list: stored or default, kept to current candidates.
     *
     * @return array<array{id:int,email:string,name:string}>
     */
    public function forBook(int $bookId, int $contextId): array
    {
        return array_values(array_map(
            fn (array $c) => ['id' => $c['id'], 'email' => $c['email'], 'name' => $c['name']],
            array_filter($this->candidates($bookId, $contextId), fn (array $c) => $c['selected'])
        ));
    }

    /**
     * The book's volume editors and the press managers, for the settings page.
     *
     * @return array<array{id:int,email:string,name:string,role:string,selected:bool}>
     */
    public function candidates(int $bookId, int $contextId): array
    {
        $editorIds = (new VolumeEditors())->forBook($bookId);
        $managerIds = Repo::user()->getCollector()
            ->filterByContextIds([$contextId])
            ->filterByRoleIds([Role::ROLE_ID_MANAGER])
            ->getIds()
            ->map(fn ($id) => (int) $id)
            ->all();
        $stored = self::parse((new VolumeSettingsRepository())->get($bookId, self::SETTING));

        $candidates = [];
        foreach ([...$editorIds, ...$managerIds] as $userId) {
            $userId = (int) $userId;
            if (isset($candidates[$userId])) {
                continue;
            }
            $user = Repo::user()->get($userId);
            if (!$user || $user->getDisabled() || trim((string) $user->getEmail()) === '') {
                continue;
            }
            $isEditor = in_array($userId, $editorIds, true);
            $candidates[$userId] = [
                'id' => $userId,
                'email' => (string) $user->getEmail(),
                'name' => (string) $user->getFullName(),
                'role' => $isEditor ? self::ROLE_VOLUME_EDITOR : self::ROLE_MANAGER,
                'selected' => $stored === null ? $isEditor : in_array($userId, $stored, true),
            ];
        }

        return array_values($candidates);
    }

    /** @return int[] */
    public function candidateIds(int $bookId, int $contextId): array
    {
        return array_column($this->candidates($bookId, $contextId), 'id');
    }
}
