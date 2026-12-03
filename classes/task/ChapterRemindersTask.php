<?php

/**
 * @file classes/task/ChapterRemindersTask.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class ChapterRemindersTask
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The daily run of the chapter deadline reminders.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\task;

use APP\core\Application;
use APP\plugins\generic\ompCollectionManager\classes\ChapterReminders;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use PKP\db\DAORegistry;
use PKP\scheduledTask\ScheduledTask;
use PKP\scheduledTask\ScheduledTaskHelper;

class ChapterRemindersTask extends ScheduledTask
{
    public const SETTING_LAST_RUN = 'remindersLastRun';

    /**
     * Runs once a day, on the first check after midnight. The day is
     * recorded first, so a second runner started meanwhile does nothing.
     */
    public function execute(): bool
    {
        $today = date('Y-m-d');
        /** @var \PKP\plugins\PluginSettingsDAO $settings */
        $settings = DAORegistry::getDAO('PluginSettingsDAO');
        if ($settings->getSetting(Application::SITE_CONTEXT_ID, OcmSchemaMigration::PLUGIN_NAME, self::SETTING_LAST_RUN) === $today) {
            return true;
        }
        $settings->updateSetting(Application::SITE_CONTEXT_ID, OcmSchemaMigration::PLUGIN_NAME, self::SETTING_LAST_RUN, $today, 'string');

        return parent::execute();
    }

    public function getName(): string
    {
        return __('plugins.generic.ompCollectionManager.reminders.taskName');
    }

    protected function executeActions(): bool
    {
        $sent = (new ChapterReminders())->run(date('Y-m-d'));
        $this->addExecutionLogEntry("Chapter reminders sent: {$sent}", ScheduledTaskHelper::SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);

        return true;
    }
}
