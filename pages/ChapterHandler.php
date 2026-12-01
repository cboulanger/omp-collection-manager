<?php

/**
 * @file pages/ChapterHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Public chapter page reached through the one-click invitation link:
 *        account setup on first open, login for returning authors, chapter
 *        status and uploads afterwards.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUser;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use PKP\db\DAORegistry;
use PKP\security\authorization\ContextRequiredPolicy;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;

class ChapterHandler extends Handler
{
    public const PAGE = 'ompCollectionManager';

    public OmpCollectionManagerPlugin $plugin;

    public function __construct(OmpCollectionManagerPlugin $plugin)
    {
        parent::__construct();
        $this->plugin = $plugin;
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function index($args, $request)
    {
        $request->redirect(null, 'index');
    }

    public function chapter($args, $request)
    {
        $key = (string) ($args[0] ?? '');
        $chapterUsers = new ChapterUserRepository();
        $chapterUser = $chapterUsers->getByLinkKey($key);

        if (!$chapterUser) {
            return $this->message($request, 'chapter.link.invalid');
        }

        $chapter = DAORegistry::getDAO('ChapterDAO')->getChapter($chapterUser->chapterId);
        if (!$chapter) {
            return $this->message($request, 'chapter.link.invalid');
        }

        $chapterUsers->markOpened($chapterUser);
        $state = (new ChapterStateRepository())->getByChapterId($chapterUser->chapterId);
        $user = $request->getUser();

        if ($user && (int) $user->getId() === (int) $chapterUser->userId) {
            return $this->display($request, 'chapter.tpl', [
                'chapterKey' => $key,
                'chapterTitle' => $this->chapterTitle($chapter),
                'chapterStatus' => $state?->status ?? ChapterState::STATUS_INVITED,
                'chapterDeadline' => $state?->deadline,
            ]);
        }

        if ($chapterUser->isRegistered()) {
            return $this->display($request, 'chapterMessage.tpl', [
                'message' => __('plugins.generic.ompCollectionManager.chapter.loginRequired'),
                'loginUrl' => $request->url(null, 'login', null, null, [
                    'source' => $request->getRequestUrl(),
                ]),
            ]);
        }

        if ($user) {
            if ($this->matchesAuthorEmail($chapterUser, $user->getEmail())) {
                $chapterUsers->attachUser($chapterUser, (int) $user->getId());

                return $request->redirect(null, self::PAGE, 'chapter', [$key]);
            }

            return $this->message($request, 'chapter.wrongUser');
        }

        if ($request->isPost()) {
            return $this->setupAccount($request, $chapterUser, $chapter, $key);
        }

        return $this->display($request, 'setupAccount.tpl', [
            'chapterKey' => $key,
            'chapterTitle' => $this->chapterTitle($chapter),
        ]);
    }

    protected function setupAccount($request, ChapterUser $chapterUser, $chapter, string $key)
    {
        if (!$request->checkCSRF()) {
            return $this->message($request, 'chapter.error');
        }

        $username = trim((string) $request->getUserVar('username'));
        $password = (string) $request->getUserVar('password');
        $givenName = trim((string) $request->getUserVar('givenName'));
        $familyName = trim((string) $request->getUserVar('familyName'));

        if ($username === '' || $password === '' || $givenName === '' || $familyName === '') {
            return $this->display($request, 'setupAccount.tpl', [
                'chapterKey' => $key,
                'chapterTitle' => $this->chapterTitle($chapter),
                'error' => __('plugins.generic.ompCollectionManager.chapter.setup.incomplete'),
            ]);
        }

        $author = Repo::author()->get($chapterUser->authorId);

        if ($author && $author->getEmail() && Repo::user()->getByEmail($author->getEmail(), true)) {
            return $this->display($request, 'chapterMessage.tpl', [
                'message' => __('plugins.generic.ompCollectionManager.chapter.existingAccount'),
                'loginUrl' => $request->url(null, 'login', null, null, [
                    'source' => $request->getRequestUrl(),
                ]),
            ]);
        }

        if (Repo::user()->getByUsername($username, true)) {
            return $this->display($request, 'setupAccount.tpl', [
                'chapterKey' => $key,
                'chapterTitle' => $this->chapterTitle($chapter),
                'error' => __('plugins.generic.ompCollectionManager.chapter.setup.usernameTaken'),
            ]);
        }

        $user = Repo::user()->newDataObject();
        $user->setUsername($username);
        $user->setEmail($author ? $author->getEmail() : '');
        $user->setPassword(Validation::encryptCredentials($username, $password));
        $user->setGivenName($givenName, $request->getContext()->getPrimaryLocale());
        $user->setFamilyName($familyName, $request->getContext()->getPrimaryLocale());
        $user->setDateRegistered(\PKP\core\Core::getCurrentDate());
        $user->setDateValidated(\PKP\core\Core::getCurrentDate());
        $user->setMustChangePassword(false);
        $userId = Repo::user()->add($user);

        $group = UserGroup::withContextIds([$request->getContext()->getId()])
            ->withRoleIds([Role::ROLE_ID_AUTHOR])
            ->orderById()
            ->first();
        if ($group) {
            UserUserGroup::create([
                'userId' => $userId,
                'userGroupId' => $group->userGroupId,
                'dateStart' => null,
                'dateEnd' => null,
                'masthead' => null,
            ]);
        }

        (new ChapterUserRepository())->attachUser($chapterUser, $userId);

        $reason = null;
        Validation::login($username, $password, $reason);

        return $request->redirect(null, self::PAGE, 'chapter', [$key]);
    }

    protected function chapterTitle($chapter): string
    {
        // getLocalizedTitle() has a strict string return type and throws on
        // chapters whose title was stored as a single localized JSON blob.
        $title = $chapter->getLocalizedData('title');

        return is_array($title) ? (string) reset($title) : (string) $title;
    }

    protected function matchesAuthorEmail(ChapterUser $chapterUser, ?string $email): bool
    {
        if (!$email) {
            return false;
        }
        $author = Repo::author()->get($chapterUser->authorId);

        return $author && strcasecmp((string) $author->getEmail(), $email) === 0;
    }

    protected function message($request, string $localeKey)
    {
        return $this->display($request, 'chapterMessage.tpl', [
            'message' => __('plugins.generic.ompCollectionManager.' . $localeKey),
        ]);
    }

    protected function display($request, string $template, array $vars)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign($vars);

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }
}
