<?php

/**
 * @file dev/devSetup.php
 *
 * Copyright (c) 2024 cboulanger
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Development-only setup helper for the local OMP container.
 *
 * Copied into tools/ by the Containerfile; never used in production.
 *
 * Usage: php tools/devSetup.php install | press | enable-plugin | users | fixtures [--reset]
 */

require dirname(__FILE__) . '/bootstrap.php';

use APP\core\Application;
use APP\facades\Repo;
use PKP\cliTool\InstallTool;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;

function devEnv(string $name, string $default): string
{
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
}

class DevInstallTool extends InstallTool
{
    public function readParams(): bool
    {
        $this->params = [
            'locale' => 'en',
            'additionalLocales' => ['de'],
            'timeZone' => devEnv('OMP_TIMEZONE', 'Europe/Berlin'),
            'filesDir' => devEnv('OMP_FILES_DIR', '/var/www/files'),
            'adminUsername' => devEnv('OMP_ADMIN_USER', 'admin'),
            'adminPassword' => devEnv('OMP_ADMIN_PASSWORD', 'ompadmin'),
            'adminPassword2' => devEnv('OMP_ADMIN_PASSWORD', 'ompadmin'),
            'adminEmail' => devEnv('OMP_ADMIN_EMAIL', 'admin@example.org'),
            'databaseDriver' => 'mysqli',
            'databaseHost' => 'localhost',
            'databaseUsername' => devEnv('OMP_DB_USER', 'omp'),
            'databasePassword' => devEnv('OMP_DB_PASSWORD', 'omp'),
            'databaseName' => devEnv('OMP_DB_NAME', 'omp'),
            'oaiRepositoryId' => 'omp.localhost',
            'enableBeacon' => 0,
        ];
        return true;
    }
}

class DevSetupTool extends \PKP\cliTool\CommandLineTool
{
    public function usage(): void
    {
        echo "Usage: php tools/devSetup.php install|press|enable-plugin|users|fixtures [--reset]\n";
    }

    public function execute(): void
    {
        switch ($this->argv[0] ?? '') {
            case 'press':
                $this->createPress();
                $this->createAuthor();
                break;
            case 'enable-plugin':
                $this->enablePlugin();
                break;
            case 'users':
                $this->createWorkflowUsers();
                break;
            case 'fixtures':
                $this->loadFixtures(in_array('--reset', $this->argv, true));
                break;
            default:
                $this->usage();
                exit(1);
        }
    }

    private function createPress(): void
    {
        $path = devEnv('OMP_PRESS_PATH', 'test');
        $contextDao = Application::getContextDAO();

        if ($contextDao->getByPath($path)) {
            echo "Press '{$path}' already exists.\n";
            return;
        }

        $context = $contextDao->newDataObject();
        $context->setData('urlPath', $path);
        $context->setData('name', [
            'en' => 'Test Press',
            'de' => 'Testpresse',
        ]);
        $context->setData('acronym', [
            'en' => 'TP',
            'de' => 'TP',
        ]);
        $context->setData('contactName', 'Press Manager');
        $context->setData('contactEmail', devEnv('OMP_ADMIN_EMAIL', 'admin@example.org'));
        $context->setData('enabled', true);
        $context->setData('primaryLocale', 'en');
        $context->setData('supportedLocales', ['en', 'de']);
        $context->setData('supportedFormLocales', ['en', 'de']);
        $context->setData('supportedSubmissionLocales', ['en', 'de']);
        $context->setData('supportedAddedSubmissionLocales', ['en', 'de']);
        $context->setData('supportedSubmissionMetadataLocales', ['en', 'de']);
        $context->setData('country', 'DE');

        $context = app()->get('context')->add($context, Application::get()->getRequest());

        echo "Created press '{$path}' (id {$context->getId()}).\n";

        $this->assignToDefaultGroup(
            $context->getId(),
            devEnv('OMP_ADMIN_USER', 'admin'),
            Role::ROLE_ID_MANAGER
        );
    }

    private function createAuthor(): void
    {
        $context = $this->getPress();
        $username = devEnv('OMP_AUTHOR_USER', 'author');

        $this->createUser(
            $context,
            $username,
            devEnv('OMP_AUTHOR_PASSWORD', 'ompauthor'),
            'Test',
            'Author',
            devEnv('OMP_AUTHOR_EMAIL', 'author@example.org'),
            $this->defaultGroupId($context->getId(), Role::ROLE_ID_AUTHOR)
        );
    }

    private function createWorkflowUsers(): void
    {
        $context = $this->getPress();
        $contextId = $context->getId();

        $this->createUser(
            $context,
            'editor',
            'ompeditor',
            'Erica',
            'Editor',
            'editor@example.org',
            $this->defaultGroupId($contextId, Role::ROLE_ID_SUB_EDITOR)
        );
        $this->createUser(
            $context,
            'reviewer',
            'ompreviewer',
            'Rita',
            'Reviewer',
            'reviewer@example.org',
            $this->defaultGroupId($contextId, Role::ROLE_ID_REVIEWER)
        );
        $this->createUser(
            $context,
            'chapterauthor',
            'ompchapter',
            'Charlie',
            'Chapterauthor',
            'chapterauthor@example.org',
            $this->defaultGroupId($contextId, Role::ROLE_ID_AUTHOR)
        );
    }

    /**
     * Demo proposals and an edited volume with one chapter per lifecycle
     * stage. See dev/LifecycleFixture.php and dev/README.md.
     */
    private function loadFixtures(bool $reset): void
    {
        require_once dirname(__FILE__) . '/../plugins/generic/ompCollectionManager/dev/LifecycleFixture.php';

        $fixture = new \APP\plugins\generic\ompCollectionManager\dev\LifecycleFixture($this->getPress());
        if ($reset) {
            $fixture->reset();
            echo "Removed previous fixture submissions.\n";
        }

        try {
            $fixture->load();
        } catch (\RuntimeException $e) {
            echo $e->getMessage() . "\n";
            exit(1);
        }

        $rows = $fixture->getSummary();
        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                $widths[$key] = max($widths[$key] ?? 0, mb_strlen($key), mb_strlen($value));
            }
        }
        $line = fn (array $cells) => implode('  ', array_map(
            fn ($key) => $key === 'access' ? $cells[$key] : $cells[$key] . str_repeat(' ', $widths[$key] - mb_strlen($cells[$key])),
            array_keys($widths)
        ));
        echo $line(array_combine(array_keys($widths), array_keys($widths))) . "\n";
        foreach ($rows as $row) {
            echo $line($row) . "\n";
        }
        echo "\nChapter author accounts use the password '" . \APP\plugins\generic\ompCollectionManager\dev\LifecycleFixture::PASSWORD . "'.\n";
    }

    private function enablePlugin(): void
    {
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');
        $contexts = Application::getContextDAO()->getAll();

        while ($context = $contexts->next()) {
            $pluginSettingsDao->updateSetting(
                $context->getId(),
                'ompcollectionmanagerplugin',
                'enabled',
                true,
                'bool'
            );
            echo "Enabled ompCollectionManager for press '{$context->getPath()}'.\n";
        }
    }

    private function getPress()
    {
        $context = Application::getContextDAO()->getByPath(devEnv('OMP_PRESS_PATH', 'test'));
        if (!$context) {
            echo "Press not found; run 'php tools/devSetup.php press' first.\n";
            exit(1);
        }
        return $context;
    }

    private function defaultGroupId(int $contextId, int $roleId): int
    {
        // Every OMP user group is flagged as default, so the lowest group id is
        // the canonical one (e.g. "author" before "volumeEditor").
        $group = UserGroup::withContextIds([$contextId])
            ->withRoleIds([$roleId])
            ->orderById()
            ->first();

        if (!$group) {
            echo "No user group found for role {$roleId}.\n";
            exit(1);
        }

        return (int) $group->userGroupId;
    }

    private function assignToDefaultGroup(int $contextId, string $username, int $roleId): void
    {
        $user = Repo::user()->getByUsername($username, true);
        if (!$user) {
            return;
        }

        $userGroupId = $this->defaultGroupId($contextId, $roleId);
        $exists = UserUserGroup::withUserId($user->getId())
            ->withUserGroupIds([$userGroupId])
            ->first();

        if ($exists) {
            return;
        }

        UserUserGroup::create([
            'userId' => $user->getId(),
            'userGroupId' => $userGroupId,
            'dateStart' => null,
            'dateEnd' => null,
            'masthead' => null,
        ]);
    }

    private function createUser(
        $context,
        string $username,
        string $password,
        string $givenName,
        string $familyName,
        string $email,
        int $userGroupId,
        string $affiliation = 'Test University',
        string $address = "Test University\nExample Street 1\n12345 Example City"
    ): void {
        if (Repo::user()->getByUsername($username, true)) {
            echo "User '{$username}' already exists.\n";
            return;
        }

        $user = Repo::user()->newDataObject();
        $user->setUsername($username);
        $user->setEmail($email);
        $user->setPassword(Validation::encryptCredentials($username, $password));
        $user->setGivenName($givenName, 'en');
        $user->setFamilyName($familyName, 'en');
        $user->setCountry('DE');
        $user->setAffiliation($affiliation, 'en');
        $user->setMailingAddress($address);
        $user->setDateRegistered(Core::getCurrentDate());
        $user->setDateValidated(Core::getCurrentDate());
        $user->setMustChangePassword(false);

        $userId = Repo::user()->add($user);

        UserUserGroup::create([
            'userId' => $userId,
            'userGroupId' => $userGroupId,
            'dateStart' => null,
            'dateEnd' => null,
            'masthead' => null,
        ]);

        echo "Created user '{$username}' (password: {$password}).\n";
    }
}

if (($argv[1] ?? '') === 'install') {
    (new DevInstallTool($argv))->execute();
} else {
    (new DevSetupTool($argv))->execute();
}
