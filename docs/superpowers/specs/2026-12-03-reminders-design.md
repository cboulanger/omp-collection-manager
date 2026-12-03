# Deadline reminders — design

Status: approved ("B, go ahead"), 2026-12-03. Branch `correspondents`
(builds on the correspondence list).

## Intent

The guide and the data model promise deadline reminders, but nothing sends
them. Authors who were invited should get a reminder before their chapter
deadline, and a few reminders after it if nothing arrived, without an
editor having to remember. These are the plugin's only automatic emails.

## Goals

- **One reminder before the deadline**: 14 days before it.
- **Overdue reminders**: the day after the deadline, then every 14 days, at
  most 3.
- Only to authors who were **sent an invitation** (not suppressed), for
  chapters **before delivery** (invited, opened, committed, writing) and
  **not paused**.
- **Pause and resume per chapter** on the chapter page, with a line saying
  what comes next.
- **Two templates** the press can edit: "Chapter deadline reminder" and
  "Chapter overdue reminder".
- Reminders show in the chapter history ("Reminder sent", "Overdue reminder
  sent").

## Non-goals

- Per-book or per-press timing settings (option C). The values are
  constants and can become settings later.
- Reminders for revisions or reviews (core handles review reminders).
- Recording reminder texts in the chapter record.

## Anti-goals

- An author who was never invited, has declined or withdrawn, or has
  delivered gets a reminder.
- The same reminder goes out twice (for example two task runs on one day,
  or the web runner and cron both running).
- An author is reminded days after their invitation, before they could act.
- Cc on a reminder; From set to anything but the press address.

## Constraints

- Sending goes through `Mailer::sendAutomaticReminder` (no Cc, Reply-To =
  the correspondence list; with the list empty, OMP's default).
- The task runs without a request user and possibly from the CLI: it sets
  the press's primary locale itself, reads templates with that locale, and
  builds URLs with the dispatcher and the press path.
- OMP 3.6 schedules plugin tasks through `HasTaskScheduler` (both the cron
  `lib/pkp/tools/scheduler.php` and the built-in web runner register them).
- With `force_dmarc_compliant_from`, PKP adds the press contact (the
  original From) to Reply-To. Accepted: replies then also reach the press.

## Approaches

- **A. A daily scheduled task with a pure schedule rule** (chosen). A
  `ReminderSchedule` class decides from a chapter's state and today's date
  whether a reminder or an overdue reminder is due, and when the next one
  comes. The task applies it to every chapter of every press where the
  plugin is enabled.
- **B. A queued job per reminder** (as core's review reminders). Rejected:
  more moving parts for a handful of emails a day; the job queue gives
  nothing the plugin needs here.
- **C. Send on page views** (when an editor opens the board). Rejected: no
  email if nobody looks.

## Design

### The rule (`classes/ReminderSchedule.php`, pure, unit-tested)

Constants: `DAYS_BEFORE = 14`, `OVERDUE_INTERVAL = 14`, `OVERDUE_MAX = 3`,
`INVITATION_GRACE = 7`.

- `due(ChapterState $state, ?string $deadline, string $today): ?string`
  returns `reminder`, `overdue` or null.
  - null if paused, not before delivery, or no deadline.
  - `reminder`: `today <= deadline <= today + 14` and no `reminder_sent`.
  - `overdue`: `deadline < today`, `overdue_count < 3`, and
    `last_overdue` is null or at least 14 days before today.
- `next(ChapterState $state, ?string $deadline, string $today): ?array{kind, date}`
  for the chapter page: the date the next reminder goes out, or null.
- `invitedLongEnough(string $invitedAt, string $today): bool`: an author is
  reminded only if their first invitation was sent at least 7 days ago.

### Sending (`classes/ChapterReminders.php`)

- For one chapter (its row, proposal, context): pick the authors with a
  sent invitation to their current address and past the grace period;
  build the mailable per author; send with
  `sendAutomaticReminder` (event `chapter_reminder` or new
  `chapter_overdue`); then mark the state (`markReminderSent` or
  `registerOverdue`) once, if at least one author was sent to (or logged
  as suppressed). No eligible author: the state stays unmarked.
- The press's primary locale is set for the run and restored afterwards.
- The deadline is the chapter's effective deadline
  (`ChapterDeadline::effective`).

### The scheduled task

- `classes/task/ChapterRemindersTask.php` extends `ScheduledTask`; it
  iterates the books with chapters before delivery in presses where the
  plugin is enabled.
- The plugin implements `HasTaskScheduler`; `registerSchedules` adds the
  task daily, named by its class, without overlapping.
- Twice in one day sends nothing new: the state is marked after each send.

### Mailables and templates

- `ChapterReminder` and `ChapterOverdueReminder`: no `Sender` trait; From
  is the press contact. Variables: `authorName`, `chapterTitle`,
  `chapterDeadline` (formatted in the press locale), `chapterUrl` (the
  author's one-click link, which keeps working after registration),
  `bookTitle`. Signed "The editors of “{$bookTitle}”" and `{$contextName}`.
- Templates `OCM_CHAPTER_REMINDER`, `OCM_CHAPTER_OVERDUE` in en and de;
  schema 6 installs them on upgrade.

### Deadline changes

- Changing a chapter's deadline (chapter page or the volume's "move
  chapters") clears `reminder_sent`, `overdue_count` and `last_overdue`:
  the new date gets its own reminders. `ChapterState::resetReminders()`.

### Chapter page

- Under the deadline: one line, e.g. "Next reminder: 12 March 2027",
  "Next overdue reminder: …", "All reminders sent", "Reminders are paused",
  or nothing applicable (delivered/closed). A button "Pause reminders" /
  "Resume reminders" (POST + CSRF, op `chapterAdminReminders`).

### Docs

- `docs/volume-editors.md`: a "Reminders" passage (timing, who gets them,
  pause, templates); `docs/workflow.md`: status done, diagram updated.

## Calls made by Claude (please check)

- **7 days' grace after an invitation**: an author invited late gets no
  reminder in their first week.
- **One state per chapter**: with several authors, a reminder is marked
  sent when at least one author got it.
- **Signed by the book's editors and the press**, not a person.
- **No pre-deadline reminder if the deadline has passed** (for example a
  chapter invited late); it gets the overdue ones.
- **Replies also reach the press contact** under DMARC (PKP's behaviour).
