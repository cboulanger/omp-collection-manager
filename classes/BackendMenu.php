<?php

/**
 * @file classes/BackendMenu.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class BackendMenu
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Adds an "Edited volumes" group to the dashboard's main menu.
 *
 * The group links to the proposals page and to the chapters board of every
 * volume that collects chapters or is complete. Press managers see all
 * volumes of the press, volume editors only the volumes they edit. Users
 * who are neither get no group.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\plugins\generic\ompCollectionManager\pages\ProposalHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumeHandler;
use APP\plugins\generic\ompCollectionManager\pages\VolumeSettingsHandler;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\security\Role;

class BackendMenu
{
    public const KEY = 'ompCollectionManager';

    public function handle(string $hookName, array $args): bool
    {
        $request = \APP\core\Application::get()->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        if (!$context || !$user) {
            return false;
        }

        $templateMgr = TemplateManager::getManager($request);
        $menu = $templateMgr->getState('menu');
        if (!is_array($menu)) {
            return false;
        }

        $isManager = $user->hasRole([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN], $context->getId());
        $bookIds = $this->boardBookIds((int) $context->getId(), (int) $user->getId(), $isManager);
        if (!$isManager && !$bookIds && !(new VolumeEditors())->booksOf((int) $user->getId(), (int) $context->getId())) {
            return false;
        }

        $page = $request->getRequestedPage();
        $op = $request->getRequestedOp();
        $args = (array) $request->getRequestedArgs();
        $onPlugin = $page === OmpCollectionManagerPlugin::PAGE;

        $submenu = [
            'proposals' => [
                'name' => __('plugins.generic.ompCollectionManager.menu.proposals'),
                'url' => $request->url(null, OmpCollectionManagerPlugin::PAGE, ProposalHandler::OP_INDEX),
                'isCurrent' => $onPlugin && $op === ProposalHandler::OP_INDEX,
            ],
        ];
        foreach ($bookIds as $bookId) {
            $book = Repo::submission()->get($bookId);
            $title = $book?->getCurrentPublication()?->getLocalizedTitle();
            if (!$title) {
                continue;
            }
            $submenu['volume' . $bookId] = [
                'name' => $title,
                'url' => $request->url(null, OmpCollectionManagerPlugin::PAGE, VolumeHandler::OP_BOARD, [$bookId]),
                'isCurrent' => $onPlugin
                    && in_array($op, [VolumeHandler::OP_BOARD, VolumeSettingsHandler::OP_PAGE, VolumeSettingsHandler::OP_SETTINGS], true)
                    && (int) ($args[0] ?? 0) === $bookId,
            ];
        }

        $group = [
            'name' => __('plugins.generic.ompCollectionManager.menu.volumes'),
            'icon' => 'Book',
            'submenu' => $submenu,
        ];

        // Place the group right after the dashboards, or first if there are none.
        $result = [];
        $placed = false;
        foreach ($menu as $key => $item) {
            $result[$key] = $item;
            if ($key === 'dashboards') {
                $result[self::KEY] = $group;
                $placed = true;
            }
        }
        if (!$placed) {
            $result = [self::KEY => $group] + $menu;
        }

        $templateMgr->setState(['menu' => $result]);

        return false;
    }

    /**
     * @return int[] book submission IDs whose chapters board the user may open
     */
    protected function boardBookIds(int $contextId, int $userId, bool $isManager): array
    {
        $bookIds = DB::table('ocm_proposals as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)
            ->whereIn('p.phase', [Phase::COLLECTION, Phase::COMPLETE])
            ->orderBy('p.submission_id')
            ->pluck('p.submission_id')
            ->map(fn ($id) => (int) $id);

        if ($isManager) {
            return $bookIds->all();
        }
        $volumeEditors = new VolumeEditors();

        return $bookIds->filter(fn (int $id) => $volumeEditors->isVolumeEditor($userId, $id))->values()->all();
    }
}
