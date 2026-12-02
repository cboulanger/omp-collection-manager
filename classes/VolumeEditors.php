<?php

/**
 * @file classes/VolumeEditors.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumeEditors
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The volume editors of a book, and their editor role on its chapter
 *        submissions.
 *
 * Volume editors take every decision about the chapters of their volume;
 * press managers and series editors act on the proposal and the book only.
 * Core lets someone take editorial decisions only through a stage
 * assignment in a user group with the manager or sub-editor role, so the
 * plugin keeps one "Volume Editor" group (sub-editor role) per press. Volume
 * editors are made members of it and are assigned through it to each chapter
 * submission of their volume, and to nothing else.
 *
 * A book's volume editors are the contributors of its current publication
 * with the Editor contributor role who have a user account (matched by
 * e-mail). If there are none, the users who submitted the book (its author
 * stage assignments) count as volume editors.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use APP\submission\Submission;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\security\Role;
use PKP\stageAssignment\StageAssignment;
use PKP\userGroup\relationships\UserGroupStage;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;

class VolumeEditors
{
    /** Plugin setting (per press) holding the ID of the Volume Editor group. */
    public const SETTING_GROUP = 'volumeEditorGroupId';

    /** Workflow stages the Volume Editor group can be assigned to. */
    public const STAGES = [
        WORKFLOW_STAGE_ID_SUBMISSION,
        WORKFLOW_STAGE_ID_INTERNAL_REVIEW,
        WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
        WORKFLOW_STAGE_ID_EDITING,
    ];

    /** @var array<int,int[]> book submission ID => user IDs */
    protected array $cache = [];

    /**
     * @return int[] user IDs of the volume editors of a book
     */
    public function forBook(int $bookSubmissionId): array
    {
        if (isset($this->cache[$bookSubmissionId])) {
            return $this->cache[$bookSubmissionId];
        }
        $book = Repo::submission()->get($bookSubmissionId);
        if (!$book) {
            return [];
        }

        $userIds = [];
        foreach ($book->getCurrentPublication()?->getData('authors') ?? [] as $contributor) {
            if (!method_exists($contributor, 'getIsEditor') || !$contributor->getIsEditor()) {
                continue;
            }
            $user = $contributor->getEmail() ? Repo::user()->getByEmail((string) $contributor->getEmail(), true) : null;
            if ($user) {
                $userIds[] = (int) $user->getId();
            }
        }
        if (!$userIds) {
            $userIds = StageAssignment::withSubmissionIds([$bookSubmissionId])
                ->withRoleIds([Role::ROLE_ID_AUTHOR])
                ->get()
                ->pluck('userId')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->cache[$bookSubmissionId] = array_values(array_unique($userIds));
    }

    public function isVolumeEditor(int $userId, int $bookSubmissionId): bool
    {
        return in_array($userId, $this->forBook($bookSubmissionId), true);
    }

    /**
     * @return int[] book submission IDs (with a proposal) the user is a volume editor of
     */
    public function booksOf(int $userId, int $contextId): array
    {
        $bookIds = \Illuminate\Support\Facades\DB::table('ocm_proposals as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)
            ->pluck('p.submission_id');

        return $bookIds->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $this->isVolumeEditor($userId, $id))
            ->values()
            ->all();
    }

    /**
     * Make the volume editors of a book the editors of all its chapter
     * submissions, and remove volume editors who no longer are.
     */
    public function sync(int $bookSubmissionId): void
    {
        $book = Repo::submission()->get($bookSubmissionId);
        if (!$book) {
            return;
        }
        $contextId = (int) $book->getData('contextId');
        $groupId = $this->groupId($contextId);
        $editors = $this->forBook($bookSubmissionId);
        foreach ($editors as $userId) {
            $this->ensureMember($userId, $groupId);
        }

        foreach ((new ChapterSubmissionRepository())->getForBook($bookSubmissionId) as $link) {
            $this->assign((int) $link->submission_id, $groupId, $editors);
        }
    }

    /**
     * @param int[] $editors
     */
    protected function assign(int $chapterSubmissionId, int $groupId, array $editors): void
    {
        $assigned = StageAssignment::withSubmissionIds([$chapterSubmissionId])
            ->withUserGroupId($groupId)
            ->get();
        foreach ($assigned as $assignment) {
            if (!in_array((int) $assignment->userId, $editors, true)) {
                $assignment->delete();
            }
        }
        $present = $assigned->pluck('userId')->map(fn ($id) => (int) $id)->all();
        foreach (array_diff($editors, $present) as $userId) {
            // Full editors: decisions, not recommendations (issue #3, decision 4).
            Repo::stageAssignment()->build($chapterSubmissionId, $groupId, $userId, false, true);
        }
    }

    protected function ensureMember(int $userId, int $groupId): void
    {
        if (!UserUserGroup::withUserId($userId)->withUserGroupIds([$groupId])->withActive()->exists()) {
            UserUserGroup::create([
                'userId' => $userId,
                'userGroupId' => $groupId,
                'dateStart' => null,
                'dateEnd' => null,
                'masthead' => false,
            ]);
        }
    }

    /**
     * The press's Volume Editor group, created on first use.
     */
    public function groupId(int $contextId): int
    {
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');
        $groupId = (int) $settings->getSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, self::SETTING_GROUP);
        $existing = $groupId ? UserGroup::withContextIds([$contextId])->withUserGroupIds([$groupId])->first() : null;
        if ($existing) {
            $this->repairNames($existing, $contextId);
            return $groupId;
        }

        [$names, $abbrevs] = $this->names($contextId);
        $group = new UserGroup([
            'roleId' => Role::ROLE_ID_SUB_EDITOR,
            'contextId' => $contextId,
            'isDefault' => false,
            'permitSelfRegistration' => false,
            'permitMetadataEdit' => true,
            'permitSettings' => false,
            'masthead' => false,
        ]);
        $group->save();
        // Settings are written once the group has an ID, as core does.
        $group->fill(['name' => $names, 'abbrev' => $abbrevs]);
        $group->save();
        $groupId = (int) $group->id;
        foreach (self::STAGES as $stageId) {
            UserGroupStage::create(['contextId' => $contextId, 'userGroupId' => $groupId, 'stageId' => $stageId]);
        }
        $settings->updateSetting($contextId, OcmSchemaMigration::PLUGIN_NAME, self::SETTING_GROUP, $groupId, 'int');

        return $groupId;
    }

    /**
     * The group's name and abbreviation in every locale of the press.
     *
     * @return array{0: array<string,string>, 1: array<string,string>}
     */
    protected function names(int $contextId): array
    {
        // The group can be created where the plugin has not registered its
        // locale files (a CLI tool, an API request), and a missing key would
        // be stored as "##key##". Registering the path again is harmless.
        Locale::registerPath(dirname(__DIR__) . '/locale');

        $context = \APP\core\Application::getContextDAO()->getById($contextId);
        $names = $abbrevs = [];
        // A press locale the plugin has no translation for (e.g. fr, es)
        // gets the English text rather than the "##key##" placeholder.
        $translate = function (string $key, string $locale): string {
            $text = __($key, [], $locale);
            return str_starts_with($text, '##') ? __($key, [], 'en') : $text;
        };
        foreach ($context->getSupportedLocales() as $locale) {
            $names[$locale] = $translate('plugins.generic.ompCollectionManager.volumeEditor.group', $locale);
            $abbrevs[$locale] = $translate('plugins.generic.ompCollectionManager.volumeEditor.abbrev', $locale);
        }

        return [$names, $abbrevs];
    }

    /**
     * Rewrite names that were stored untranslated: missing, a "##key##"
     * placeholder, or the English text in another locale (the group was
     * created before that locale had a translation). Names a press manager
     * changed are kept.
     */
    protected function repairNames(UserGroup $group, int $contextId): void
    {
        $stored = ['name' => (array) $group->name, 'abbrev' => (array) $group->abbrev];
        $isUntranslated = function (string $field, string $locale) use ($stored): bool {
            $value = (string) ($stored[$field][$locale] ?? '');
            $english = (string) ($stored[$field]['en'] ?? '');
            return $value === ''
                || str_starts_with($value, '##')
                || (!str_starts_with($locale, 'en') && $value === $english);
        };
        [$names, $abbrevs] = $this->names($contextId);
        $changed = false;
        foreach ([['name', $names], ['abbrev', $abbrevs]] as [$field, $fresh]) {
            foreach ($fresh as $locale => $value) {
                // A locale without a translation keeps the English fallback,
                // which counts as untranslated but needs no rewrite.
                if ($isUntranslated($field, $locale)
                    && !str_starts_with($value, '##')
                    && $value !== (string) ($stored[$field][$locale] ?? '')) {
                    $stored[$field][$locale] = $value;
                    $changed = true;
                }
            }
        }
        if (!$changed) {
            return;
        }
        $group->fill($stored);
        $group->save();
    }
}
