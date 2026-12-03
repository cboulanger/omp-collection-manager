<?php

/**
 * @file classes/Mailer.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Mailer
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Single gateway for all chapter-author email. Messages require an
 *        explicit editor action; only reminders may be sent automatically.
 *        Every recipient gets an individual message, never a shared CC.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use APP\core\Application;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use Illuminate\Support\Facades\Mail;
use PKP\db\DAORegistry;
use APP\facades\Repo;
use PKP\mail\Mailable;

class Mailer
{
    public const SETTING_SUPPRESS_EMAILS = 'emailsSuppressed';

    protected EmailLogRepository $log;

    /** The log row written last by dispatch(), for a record entry. */
    protected ?int $lastLogId = null;

    public function __construct(protected int $contextId, protected ?int $sentBy = null)
    {
        $this->log = new EmailLogRepository();
    }

    public static function emailsSuppressed(int $contextId): bool
    {
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');
        return (bool) $pluginSettingsDao->getSetting(
            $contextId,
            OcmSchemaMigration::PLUGIN_NAME,
            self::SETTING_SUPPRESS_EMAILS
        );
    }

    public function lastLogId(): ?int
    {
        return $this->lastLogId;
    }

    public function sendEditorApproved(
        Mailable $mailable,
        array $recipients,
        string $event,
        ?int $submissionId = null,
        ?int $chapterId = null,
        ?string $subject = null,
        ?string $bodyHtml = null
    ): int {
        // An editor may send an edited text; it replaces the template's.
        return $this->dispatch(true, false, $mailable, $recipients, $event, $submissionId, $chapterId, $subject, $bodyHtml);
    }

    public function sendAutomaticReminder(
        Mailable $mailable,
        array $recipients,
        string $event,
        ?int $submissionId = null,
        ?int $chapterId = null
    ): int {
        return $this->dispatch(false, true, $mailable, $recipients, $event, $submissionId, $chapterId);
    }

    protected function dispatch(
        bool $editorApproved,
        bool $automatic,
        Mailable $mailable,
        array $recipients,
        string $event,
        ?int $submissionId,
        ?int $chapterId,
        ?string $subject = null,
        ?string $bodyHtml = null
    ): int {
        $suppressed = self::emailsSuppressed($this->contextId);
        $recipients = array_values(array_filter(
            $recipients,
            fn ($recipient) => $recipient && trim((string) $recipient->getEmail()) !== ''
        ));

        if (!$editorApproved && !$automatic) {
            throw new EditorApprovalRequiredException(
                'Chapter author email requires an editor-approved send; only reminders may be automatic'
            );
        }

        $sent = 0;
        $this->lastLogId = null;
        foreach ($recipients as $recipient) {
            $email = (string) $recipient->getEmail();
            $this->lastLogId = $this->log->log(
                $event,
                $email,
                $suppressed,
                $mailable::class,
                $this->sentBy,
                $submissionId,
                $chapterId
            );
            if ($suppressed) {
                continue;
            }
            $template = Repo::emailTemplate()->getByKey($this->contextId, $mailable::getEmailTemplateKey());
            if (!$template) {
                $this->lastLogId = $this->log->log($event, $email, true, $mailable::class, $this->sentBy, $submissionId, $chapterId);
                continue;
            }
            $mailable->subject($subject ?? (string) $template->getLocalizedData('subject'));
            $mailable->body($bodyHtml ?? (string) $template->getLocalizedData('body'));
            $sender = $this->sentBy ? Repo::user()->get($this->sentBy) : null;
            if ($sender) {
                $mailable->sender($sender);
            } else {
                $context = Application::getContextDAO()->getById($this->contextId);
                $mailable->from((string) $context->getData('contactEmail'), (string) $context->getData('contactName'));
            }
            Mail::send($mailable->recipients([$recipient]));
            $sent++;
        }

        return $sent;
    }
}
