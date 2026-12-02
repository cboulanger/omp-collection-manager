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
        if ($groupId && UserGroup::withContextIds([$contextId])->withUserGroupIds([$groupId])->exists()) {
            return $groupId;
        }

        $context = \APP\core\Application::getContextDAO()->getById($contextId);
        $names = $abbrevs = [];
        foreach ($context->getSupportedLocales() as $locale) {
            $names[$locale] = __('plugins.generic.ompCollectionManager.volumeEditor.group', [], $locale);
            $abbrevs[$locale] = __('plugins.generic.ompCollectionManager.volumeEditor.abbrev', [], $locale);
        }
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
}
