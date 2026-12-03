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

use APP\plugins\generic\ompCollectionManager\classes\ChapterReminders;
use PKP\scheduledTask\ScheduledTask;
use PKP\scheduledTask\ScheduledTaskHelper;

class ChapterRemindersTask extends ScheduledTask
{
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
