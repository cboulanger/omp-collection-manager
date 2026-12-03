# Deadline reminders Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Send chapter deadline reminders (14 days before) and overdue reminders (day after, every 14 days, max 3) from a daily scheduled task, with a per-chapter pause.

**Architecture:** A pure `ReminderSchedule` decides what is due; `ChapterReminders` sends for one chapter through `Mailer::sendAutomaticReminder`; a `ScheduledTask` registered via `HasTaskScheduler` runs it daily. The chapter page shows the next reminder and a pause toggle.

**Tech Stack:** OMP 3.6 plugin, PHP 8.2, Smarty, PHPUnit (`dev/omp-dev.sh test`), dev container `omp-cm-co`.

**Spec:** `docs/superpowers/specs/2026-12-03-reminders-design.md`

## Global Constraints

- `DAYS_BEFORE = 14`, `OVERDUE_INTERVAL = 14`, `OVERDUE_MAX = 3`, `INVITATION_GRACE = 7`.
- Reminders: no Cc, From = press contact, Reply-To from `Correspondents` via `Mailer` (withCc false).
- Mail log events: `chapter_reminder` (existing `EVENT_REMINDER`), `chapter_overdue` (new `EVENT_OVERDUE`).
- Template keys `OCM_CHAPTER_REMINDER`, `OCM_CHAPTER_OVERDUE`; texts in `locale/{en,de}/emails.po`; schema version 6.
- No request user in the task: locale = press primary locale, URLs via dispatcher with the press path.

## Review Focus

- Two runs on the same day (cron + web runner): the second sends nothing.
- Deadline moved after an overdue reminder: overdue counter resets, the new date gets a pre-deadline reminder.
- Author invited 3 days before the window: no reminder until 7 days after the invitation.
- Chapter with no deadline, delivered, declined, or paused: nothing sent, page line says so.
- Plugin emails suppressed: reminders logged as suppressed and the state marked (no daily repeat).

---

### Task 1: The schedule rule and resetting on deadline changes

**Files:**
- Create: `classes/ReminderSchedule.php`, `tests/Unit/ReminderScheduleTest.php`
- Modify: `classes/ChapterState.php` (add `resetReminders()`), `pages/ChapterAdminHandler.php::chapterAdminDeadline`, `classes/volume/DeadlineMover.php`

**Interfaces:**
- Produces: `ReminderSchedule::due(ChapterState $s, ?string $deadline, string $today): ?string` (`ReminderSchedule::REMINDER`='reminder' | `OVERDUE`='overdue' | null); `ReminderSchedule::next(ChapterState $s, ?string $deadline, string $today): ?array{kind:string,date:string}` (date Y-m-d; null when nothing more will be sent); `ReminderSchedule::invitedLongEnough(string $invitedAt, string $today): bool`; `ChapterState::resetReminders(): void`.

- [ ] Step 1: tests — `due`: paused → null; delivered → null; no deadline → null; deadline today+14 → reminder; today+15 → null; today → reminder; reminderSent set & deadline future → null; deadline yesterday, count 0 → overdue; count 1 lastOverdue today-13 → null, today-14 → overdue; count 3 → null; deadline passed, reminderSent null → overdue (never reminder). `next`: future deadline, no reminder → deadline-14 (or today if inside window); reminder sent → deadline+1 overdue; overdue count 1 lastOverdue L → L+14; count 3 → null; paused → null. `invitedLongEnough('2026-12-01 10:00:00','2026-12-08')` true, `'2026-12-02 …'` false. `resetReminders` clears reminderSent, overdueCount=0, lastOverdue=null.
- [ ] Step 2: run `dev/omp-dev.sh test --filter ReminderSchedule` → FAIL (class missing).
- [ ] Step 3: implement; `lastOverdue`/`invitedAt` are datetimes — compare on the date part.
- [ ] Step 4: tests PASS; replace `reminderSent = null` in `chapterAdminDeadline` and `DeadlineMover::apply` with `resetReminders()`.
- [ ] Step 5: full suite green; commit.

### Task 2: Mailables, templates, history

**Files:**
- Create: `mailables/ChapterReminder.php`, `mailables/ChapterOverdueReminder.php`
- Modify: `emailTemplates.xml`, `locale/{en,de}/emails.po`, `locale/{en,de}/locale.po` (mailable names/descriptions, history label `chapterAdmin.history.overdue`), `classes/EmailLogRepository.php` (`EVENT_OVERDUE`), `classes/chapterAdmin/ChapterHistory.php` (map `chapter_overdue` → `overdue`), `OmpCollectionManagerPlugin.php` (register mailables; `$installed < 6` installs both templates with `true`), `OcmSchemaMigration.php` (`SCHEMA_VERSION = 6`), `tests/Unit/ChapterHistoryTest.php`.

**Interfaces:**
- Produces: `new ChapterReminder(Context $c, string $authorName, string $chapterTitle, string $chapterDeadline, string $chapterUrl, string $bookTitle)`; `ChapterOverdueReminder` same constructor (extends `ChapterReminder`). Neither uses `Sender`; `fromRoleIds` empty-safe; `toRoleIds = [ROLE_ID_AUTHOR]`.

- [ ] Step 1: history test: a `chapter_overdue` log row maps to event `overdue` → FAIL.
- [ ] Step 2: implement mapping, constant, mailables, templates (en and de bodies: salutation, deadline sentence, link "Open your chapter page", "If you need more time, reply to this email.", sign-off `<p>Kind regards,<br>The editors of “{$bookTitle}”<br>{$contextName}</p>`).
- [ ] Step 3: suite green; in container, `fixtures` then load a page: schema 6 installs both templates (check `email_templates_default_data` keys); commit.

### Task 3: Sending and the scheduled task

**Files:**
- Create: `classes/ChapterReminders.php`, `classes/task/ChapterRemindersTask.php`
- Modify: `classes/Mailer.php` (`sendAutomaticReminder(..., ?string $locale = null)`; template text read with `$locale`; `$mailable->setLocale($locale)`), `classes/ChapterStateRepository.php` (`getReminderCandidates(): ChapterState[]` before delivery, not paused), `OmpCollectionManagerPlugin.php` (implements `HasTaskScheduler`)

**Interfaces:**
- Consumes: Task 1 rule, Task 2 mailables and `EVENT_OVERDUE`.
- Produces: `ChapterReminders::run(string $today): int` (emails sent or logged, all presses where plugin enabled); `ChapterReminders::forChapter(ChapterRow $row, Proposal $proposal, Context $context, string $today): int`.

- [ ] Step 1: in container, set chapter deadline today+10 on an invited chapter whose invitation log row is backdated 8 days; run the task via `php lib/pkp/tools/scheduler.php run` (or a CLI snippet calling `(new ChapterRemindersTask())->execute()`) → nothing happens (RED: task missing).
- [ ] Step 2: implement; locale switched with `Locale::setLocale` and restored in `finally`.
- [ ] Step 3: run again → app log shows one reminder to the author, From = press contact, Reply-To = list, no Cc; mail log row `chapter_reminder`; state `reminder_sent` set. Run a second time → nothing new.
- [ ] Step 4: set deadline yesterday (state reset) → overdue sent, count 1; again → nothing. Paused chapter → nothing. Author invited 2 days ago → nothing.
- [ ] Step 5: suite green; commit.

### Task 4: Chapter page line and pause toggle

**Files:**
- Modify: `pages/ChapterAdminHandler.php` (`OP_REMINDERS = 'chapterAdminReminders'` in `OPS`; page vars `reminderLine`, `remindersPaused`, `remindersApply`), `templates/chapterAdmin.tpl`, `locale/{en,de}/locale.po`.

- [ ] Step 1: headless check: POST pause on chapter 3 → RED (op missing).
- [ ] Step 2: implement: POST + CSRF + `chapterContext` access; creates state if missing; redirects with `saved=reminders`. Line: "Next reminder: {date}", "Next overdue reminder: {date}", "All reminders have been sent", "Reminders are paused"; hidden when delivered/closed.
- [ ] Step 3: headless: pause → line "Reminders are paused", button "Resume reminders"; resume → next date shown. Commit.

### Task 5: Docs

**Files:** `docs/volume-editors.md` (a "Reminders" passage near the deadline section, the Emails rules' template list naming both templates), `docs/workflow.md` (diagram node no longer planned, status table "done").

- [ ] Step 1: write; Step 2: commit.
