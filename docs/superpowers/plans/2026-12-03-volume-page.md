# Volume Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A per-volume page for chapter authors (invited or registered) and volume editors, maintained through a Settings tab of the volume.

**Architecture:** Plain Smarty pages and POST forms like the existing chapters board and chapter page. Volume data lives in four new `ocm_volume_*` tables (schema version 3) behind small repositories. A `VolumePage` assembler builds one view model used by the author page and the backend preview. Pure logic (timeline states, progress counts, the deadline-follow rule, `.ics` output) sits in dependency-free classes with PHPUnit tests.

**Tech Stack:** PHP 8.2, OMP 3.6 (`Repo`, `DAORegistry`, `app()->get('file')`, Laravel query builder/Schema), Smarty, PHPUnit from OMP's vendor dir.

**Spec:** `docs/superpowers/specs/2026-12-03-volume-page-design.md`

## Global Constraints

- Namespace root `APP\plugins\generic\ompCollectionManager`; new pure classes in `classes/volume/`.
- All new tables are prefixed `ocm_`, created idempotently in `OcmSchemaMigration::up()`; `SCHEMA_VERSION = 3`.
- All forms POST with `{csrf}` and `$request->checkCSRF()`.
- All author mail goes through `Mailer::sendEditorApproved()`; one recipient per message.
- Every new locale key exists in `locale/en/locale.po` and `locale/de/locale.po`; email texts in both `emails.po`.
- Templates include `ocmStyles.tpl` and use the `ocm-*` classes; no JS build.
- Volume editors are book *authors*: never rely on editorial permissions on the book.
- Progress counts and the table of contents never include Closed-column chapters; nothing names a chapter's status.

## Review Focus

1. A link key of volume A used to fetch a file of volume B (`volumeFile/{key}/{fileId}`) must be refused — file must belong to the key's book. Test: Task 3 step "cross-volume file".
2. A registered author's link opened while logged out (or as another user) must show login-required, not the page. Test: Task 3 manual matrix.
3. Restricted site access: `about/{key}` and `volumeFile/{key}/…` reachable without login for unregistered keys; backend ops still require login. Test: Task 3 manual matrix with `restrictSiteAccess` on.
4. Timeline save with no row marked as chapter deadline, or with the marked row lacking a real date: first is valid and leaves deadlines untouched; second is rejected with a message, nothing saved. Test: Task 1 unit tests + Task 4 manual.
5. Announcement email to an author of two chapters and to a not-yet-invited author: one mail for the first, none for the second. Test: Task 1 unit test `AnnouncementRecipients` + Task 5 log check.

---

### Task 1: Pure logic and a unit-test runner

**Files:**
- Create: `classes/volume/Milestone.php`, `classes/volume/Timeline.php`, `classes/volume/ProgressCounts.php`, `classes/volume/DeadlineFollow.php`, `classes/volume/IcsCalendar.php`, `classes/volume/AnnouncementRecipients.php`, `classes/volume/CitationStyles.php`
- Create: `tests/bootstrap.php`, `tests/phpunit.xml`, `tests/Unit/TimelineTest.php`, `tests/Unit/ProgressCountsTest.php`, `tests/Unit/DeadlineFollowTest.php`, `tests/Unit/IcsCalendarTest.php`, `tests/Unit/AnnouncementRecipientsTest.php`
- Modify: `dev/omp-dev.sh` (new `test` command)

**Interfaces (Produces):**
- `final class Milestone { public function __construct(public ?int $id, public int $seq, public string $label, public ?string $date /* Y-m-d */, public ?string $dateText, public bool $isChapterDeadline) }`
- `Timeline::states(Milestone[] $milestones, string $today): array` → `list<array{milestone: Milestone, state: 'done'|'now'|'none'}>` in seq order. Dated before today → done; first dated ≥ today → now; later dated → none; undated → none.
- `Timeline::next(Milestone[] $milestones, string $today): ?Milestone` — the "now" milestone.
- `Timeline::validate(Milestone[] $milestones): ?string` — returns a locale key or null. At most one chapter deadline; the chapter-deadline milestone must have `date`; every label non-empty; `date` matches `/^\d{4}-\d{2}-\d{2}$/` and is a valid date. Keys: `plugins.generic.ompCollectionManager.settings.timeline.error.deadlineDate`, `.error.label`, `.error.date`, `.error.twoDeadlines`.
- `Timeline::parseDateInput(string $input): array{0: ?string, 1: ?string}` — `[date, dateText]`; `YYYY-MM-DD` → date, other non-empty text → dateText.
- `ProgressCounts::fromColumns(array<string,int> $columnCounts): array{total:int, notStarted:int, writing:int, review:int, accepted:int}` — keys of input are `ChapterRow::COLUMN_*` strings; `closed` ignored.
- `DeadlineFollow::follows(?string $chapterDeadline, ?string $previousVolumeDeadline): bool` — true when chapter deadline is null/empty or equal to previous volume deadline.
- `IcsCalendar::render(string $calendarName, Milestone[] $milestones, string $uidDomain, string $stamp): string` — VCALENDAR with one all-day VEVENT per dated milestone (`DTSTART;VALUE=DATE:YYYYMMDD`, `DTEND` = next day, `SUMMARY` = label escaped per RFC 5545 (`\\`, `\;`, `\,`, newline → `\n`), `UID` = `ocm-{id}@{uidDomain}`, `DTSTAMP` = `$stamp`), CRLF line endings.
- `AnnouncementRecipients::select(array $candidates): array` — input `list<array{email: string, chapterNumber: int, linkKey: string, chapterId: int, name: string, invited: bool, settled: bool}>`; output same shape, filtered to `invited && !settled && email !== ''`, deduplicated case-insensitively by email keeping the lowest `chapterNumber`, sorted by chapterNumber.
- `CitationStyles::PRESETS: array<string, array{label: string, csl: string}>` with keys `chicago-notes`, `chicago-author-date`, `apa`, `harvard`, `mla`, `oscola`, CSL URLs at `https://www.zotero.org/styles/<id>`; `CitationStyles::get(string $key): ?array`.

- [ ] **Step 1: Test runner.** `tests/bootstrap.php` registers an `spl_autoload_register` mapping `APP\plugins\generic\ompCollectionManager\` to the plugin root (namespace segments → directories). `tests/phpunit.xml` uses that bootstrap and the `tests/Unit` directory. Add to `dev/omp-dev.sh`:
  `test) "$PODMAN" run --rm --entrypoint "" -v "$PLUGIN_DIR:/plugin:ro" -w /var/www/html "$IMAGE" lib/pkp/lib/vendor/bin/phpunit -c /plugin/tests/phpunit.xml "${@:2}" ;;`
  plus a line in the usage comment and `dev/README.md`; make `CONTAINER` overridable via `OMP_CONTAINER` (see "Dev container for this branch").
- [ ] **Step 2: Write the failing tests** with these cases (today = `2027-01-01`):
  - Timeline states: `[2026-10-01, 2027-01-16, 2027-03-15, 'Autumn 2027'(text)]` → `done, now, none, none`; all past → all done and `next()` null; milestone dated today → `now`.
  - validate: no chapter deadline → null; chapter deadline with `dateText` only → `.error.deadlineDate`; two marked → `.error.twoDeadlines`; `2027-02-30` → `.error.date`; empty label → `.error.label`.
  - parseDateInput: `'2027-01-16'` → `['2027-01-16', null]`; `' Autumn 2027 '` → `[null, 'Autumn 2027']`; `''` → `[null, null]`.
  - ProgressCounts: `{invitation:3, writing:3, review:4, accepted:1, closed:2}` → total 11, notStarted 3, writing 3, review 4, accepted 1.
  - DeadlineFollow: `(null,'2027-01-16')` true; `('', null)` true; `('2027-01-16','2027-01-16')` true; `('2027-02-01','2027-01-16')` false; `('2027-02-01', null)` false.
  - IcsCalendar: two milestones, one undated → exactly one `BEGIN:VEVENT`; contains `DTSTART;VALUE=DATE:20270116`, `DTEND;VALUE=DATE:20270117`; label `First drafts, due; now` → `SUMMARY:First drafts\, due\; now`; every line ends with `\r\n`.
  - AnnouncementRecipients: same email `A@x.org` on chapters 7 and 3 → one entry with chapterNumber 3; `invited=false` dropped; `settled=true` dropped; empty email dropped.
- [ ] **Step 3: Run** `dev/omp-dev.sh test` → FAIL (classes missing).
- [ ] **Step 4: Implement** the seven classes per the interfaces (no OMP dependencies).
- [ ] **Step 5: Run** `dev/omp-dev.sh test` → all green.
- [ ] **Step 6: Commit** `Add volume page logic: timeline, progress counts, deadline rule, calendar`.

### Task 2: Schema version 3 and repositories

**Files:**
- Modify: `OcmSchemaMigration.php` (version 3 tables, `down()`), `OmpCollectionManagerPlugin.php` (`upgradeSchema()` also installs the new email template), `classes/ProposalRepository.php` (`delete()` cascades), `emailTemplates.xml`, `version.xml` (release `0.2.0.0`, date 2026-12-03)
- Create: `classes/volume/VolumeSettingsRepository.php`, `classes/volume/MilestoneRepository.php`, `classes/volume/VolumeFileRepository.php`, `classes/volume/AnnouncementRepository.php`

**Interfaces (Produces):**
- Tables exactly as the spec's "Data model" (plus `ocm_volume_settings` primary key `(submission_id, setting_name)`; indexes named `ocm_volume_milestones_submission`, `ocm_volume_files_submission`, `ocm_volume_announcements_submission`).
- `VolumeSettingsRepository`: `const KEYS` (the spec's setting names); `all(int $bookId): array<string,string>`; `get(int $bookId, string $name, string $default = ''): string`; `saveMany(int $bookId, array<string,string> $values): void` (only names in `KEYS`; empty string deletes the row); `deleteForBook(int $bookId): void`; `bool(int $bookId, string $name, bool $default): bool`.
- `MilestoneRepository`: `forBook(int $bookId): Milestone[]` (seq order); `replace(int $bookId, Milestone[] $milestones): void` (transaction: delete + insert, seq renumbered 0..n); `deleteForBook(int $bookId): void`.
- `VolumeFileRepository`: `forBook(int $bookId): list<object>` (rows ordered by seq); `get(int $volumeFileId): ?object`; `add(int $bookId, int $fileId, string $label, string $originalName, int $userId): int`; `update(int $volumeFileId, array $fields): void`; `delete(int $volumeFileId): void` (also `app()->get('file')->delete($fileId)`); `deleteForBook(int $bookId): void`.
- `AnnouncementRepository`: `forBook(int $bookId): list<object>` newest first; `post(int $bookId, string $body, int $userId): int`; `markEmailed(int $id): void`; `deleteForBook(int $bookId): void`.
- Email template `OCM_VOLUME_ANNOUNCEMENT` registered in `emailTemplates.xml` (texts in Task 5).

- [ ] **Step 1:** Add the tables in `up()` guarded by `Schema::hasTable`, bump `SCHEMA_VERSION` to 3, add them to `down()`.
- [ ] **Step 2:** In `upgradeSchema()`, after `(new OcmSchemaMigration())->up()`, call `Repo::emailTemplate()->dao->installEmailTemplates($this->getInstallEmailTemplatesFile(), [], 'OCM_VOLUME_ANNOUNCEMENT', true)` when `$installed < 3`.
- [ ] **Step 3:** Implement the four repositories; `ProposalRepository::delete()` calls each `deleteForBook($submissionId)` of the proposal before deleting it.
- [ ] **Step 4: Verify** in the worktree's dev container (see "Dev container for this branch" below): `podman exec omp-cm-vp bash -lc "mysql -uomp -pomp omp -e 'SHOW TABLES LIKE \"ocm_volume%\"'"` lists four tables; plugin setting `schemaVersion` = 3; `email_templates_default_data` has `OCM_VOLUME_ANNOUNCEMENT` rows. Then `php -l` on every new file inside the container.
- [ ] **Step 5: Commit** `Add volume settings, milestones, files and announcements (schema 3)`.

### Task 3: Author-facing volume page

**Files:**
- Create: `classes/volume/VolumePage.php`, `pages/VolumePageHandler.php`, `templates/volumeAbout.tpl` (frontend wrapper), `templates/volumeContent.tpl` (shared partial), `templates/volumeStyles.tpl`
- Modify: `OmpCollectionManagerPlugin.php` (routing, login exemptions), `pages/ChapterHandler.php` (vars `volumePageUrl` for chapter and setup pages), `templates/chapter.tpl`, `templates/setupAccount.tpl`, `locale/en/locale.po`, `locale/de/locale.po`

**Interfaces:**
- Consumes: Task 1 classes; Task 2 repositories; `VolumeOverview::board()`, `ChapterRow`, `ProposalRepository::getBySubmissionId()`, `Phase::isCollectionPhase()`.
- Produces:
  - `VolumePage::__construct(Proposal $proposal)`; `VolumePage::build($request, ?ChapterRow $ownChapter, string $fileUrlBase, ?string $calendarUrl): array` — template vars: `bookTitle, series, editors (list{name, affiliation}), abstract (HTML), concept, announcement (?{body,date,by}), olderAnnouncements, progress (?ProgressCounts array, null when hidden), timeline (Timeline::states output flattened to {label, display, state}), nextMilestone (?{label, display, days}), guidelines (list{label, value}) in spec order, citation (?{label, csl}), citationNotes, houseStyle, contact, files (list{label, url, ext, size}), toc (?list{number, title, author?}), ownChapter (?{number, title, statusLabel, deadline, daysLeft, url}), calendarUrl, messageUrl`.
  - Editors: contributors of the current publication with `getIsEditor()`, in `seq` order, name `getFullName()`, affiliation `getLocalizedAffiliationNamesAsString()` if present else empty.
  - `VolumePageHandler` ops: `const OP_ABOUT = 'about'`, `OP_FILE = 'volumeFile'`, `OP_CALENDAR = 'volumeCalendar'`; `const LOGIN_EXEMPT_OPS = [self::OP_ABOUT, self::OP_FILE, self::OP_CALENDAR]` (all three still check the key; `volumeFile` with a numeric book id requires the backend access rule from Task 4).
  - `VolumePageHandler::accessByKey($request, string $key): array{0: ?Proposal, 1: ?ChapterRow, 2: ?string /* error locale key */}` implementing the spec's rules: invalid → `chapter.link.invalid`; settled → `chapter.closed`; registered and not logged in as that user → `'loginRequired'` (render the existing `chapterMessage.tpl` with loginUrl like `ChapterHandler::chapter()`); phase not collection/complete → `chapter.link.invalid`. Does **not** call `markOpened()` or change contribution.

- [ ] **Step 1:** Route `about`, `volumeFile`, `volumeCalendar` to `VolumePageHandler` in `loadPageHandler()`; in `exemptChapterLinks()` also exempt `VolumePageHandler::LOGIN_EXEMPT_OPS`.
- [ ] **Step 2:** Implement `VolumePage::build()`; `messageUrl` = chapter submission workflow URL via `Repo::submission()->getWorkflowUrlByUserRoles()` when the visitor is logged in and owns the chapter submission, else `mailto:` of the first email address found in the `contact` setting (regex), else null.
- [ ] **Step 3:** Implement `about/{key}` (frontend `display()` like `ChapterHandler::display()`), `volumeFile/{keyOrBookId}/{volumeFileId}` (load row, **refuse unless `row->submission_id` equals the resolved book id**, stream with `app()->get('file')->download($row->file_id, $row->original_name)`), `volumeCalendar/{key}` (`header('Content-Type: text/calendar; charset=utf-8')`, attachment `volume.ics`, body from `IcsCalendar::render(bookTitle, milestones, host, gmdate('Ymd\THis\Z'))`).
- [ ] **Step 4:** Templates per the mockup (`.superpowers/brainstorm/…/volume-page.html` view ①): `volumeContent.tpl` renders everything except the header chrome, the "Your chapter" box only when `ownChapter`; empty sections omitted; `volumeStyles.tpl` holds the new CSS (`ocm-mine`, `ocm-annc`, `ocm-bar`, `ocm-tl`, `ocm-facts`, sidebar grid collapsing below 800px).
- [ ] **Step 5:** `chapter.tpl`: "About this volume" link after the `chapter.inBook` line; `setupAccount.tpl`: "Read about the volume before you decide" link. Both from a `volumePageUrl` var set in `showChapter()` and `setupVars()`.
- [ ] **Step 6:** Locale keys `plugins.generic.ompCollectionManager.volumePage.*` (en, de) for every heading and label in the mockup.
- [ ] **Step 7: Verify** (worktree dev container with fixtures loaded), using `curl -s -o /dev/null -w '%{http_code}'` and a browser screenshot:
  - chapter 2's link (unregistered) → `about/{key}` 200 with "Your chapter" and no login; `chapter_users.date_first_opened` for chapter 1 unchanged after visiting chapter 1's `about` link.
  - chapter 5's key logged out → login-required message; logged in as `fxch05` → page.
  - chapter 4 (declined) key → closed message.
  - **cross-volume file:** a key of *Rivers* with a `volumeFile` id belonging to *Watching the Watchers* → refused (no file body).
  - with `UPDATE press_settings SET setting_value=1 WHERE setting_name='restrictSiteAccess'`: chapter 2's `about` link still 200; restore afterwards.
- [ ] **Step 8: Commit** `Add the volume page for chapter authors`.

### Task 4: Backend tabs and settings (book, timeline, guidelines, visibility)

**Files:**
- Modify: `pages/VolumeHandler.php` (ops `volumePage`, `volumeSettings`, `saveVolumeSettings`), `templates/volume.tpl` (tab bar), `classes/BackendMenu.php` (`isCurrent` true for all three ops)
- Create: `templates/volumeTabs.tpl`, `templates/volumePreview.tpl`, `templates/volumeSettings.tpl`, `classes/volume/DeadlineMover.php`
- Modify: locale en/de

**Interfaces:**
- Consumes: Task 1–3.
- Produces:
  - `VolumeHandler::OPS` gains `OP_PAGE = 'volumePage'`, `OP_SETTINGS = 'volumeSettings'`, `OP_SAVE = 'saveVolumeSettings'`; all use `proposalFor()`; save is allowed for volume editors and press managers.
  - `saveVolumeSettings` POST field `section` ∈ `timeline|guidelines|visibility|files|announcement` (last two Task 5); redirects to `volumeSettings/{bookId}?section=…&saved=1`, or re-renders with an error and the posted values.
  - Timeline form fields: `milestones[i][date]`, `milestones[i][label]`, `chapterDeadline` (= row index), `moveRow`/`moveDir` (up/down buttons submit the form with the current rows; nothing persisted until Save), `addRow`, `removeRow`, `moveChapters` (checkbox).
  - `DeadlineMover::apply(Proposal $proposal, ?string $newDeadline, bool $moveChapters): int` — writes `deadline_default` via `ProposalRepository::save()`; if `$moveChapters` and `$newDeadline` differs, for each `VolumeOverview::chapters()` row that is not settled, contribution before `delivered`, and `DeadlineFollow::follows(row->state->deadline, previous)`, calls `ChapterStateRepository::setDeadline()` and resets `reminder_sent` to null; returns moved count. `DeadlineMover::counts(Proposal $proposal): array{follow:int, own:int}` for the checkbox label.
  - Prefill on first use: if `MilestoneRepository::forBook()` empty → one row `Chapter deadline`/`deadline_default`, marked iff `deadline_default` set.

- [ ] **Step 1:** `volumeTabs.tpl` (Chapters | Volume page | Settings) included in `volume.tpl` below the heading, and in the two new templates.
- [ ] **Step 2:** `volumePage/{bookId}` renders `volumePreview.tpl` = backend wrapper + `volumeContent.tpl` with `ownChapter=null`, file URLs `volumeFile/{bookId}/{id}`.
- [ ] **Step 3:** `volumeSettings` with vertical sub-tabs (links `?section=`), sections From the book (read-only rows + "Edit in book workflow" via `getWorkflowUrlByUserRoles`), Timeline, Author guidelines (citation select from `CitationStyles::PRESETS` + `other`), Visibility. Saving validates with `Timeline::validate()`; on success `MilestoneRepository::replace()` then `DeadlineMover::apply()` with the marked row's date (or skip when none marked).
- [ ] **Step 4:** `volumeFile/{bookId}/{id}` access via `proposalFor()` (Task 3 handler calls a shared static check `VolumeHandler::canManage($request, int $bookId): ?Proposal` — make `proposalFor` public static-compatible or extract it).
- [ ] **Step 5: Verify** as `fxvoled`: tabs switch; save a 3-row timeline marking row 2 → board summary shows new deadline; chapters 1–3, 5 moved, chapter 6 (own date? check fixture value) per rule, chapters ≥7 untouched (query `ocm_chapter_state`); mark a row with "Autumn 2027" → error, nothing saved; save with no row marked → `deadline_default` unchanged. As `fxch05` → `volumeSettings/{bookId}` refused. As `admin` → can save.
- [ ] **Step 6: Commit** `Add the volume settings tab: timeline, guidelines, visibility`.

### Task 5: Downloads, announcement and emails

**Files:**
- Create: `mailables/VolumeAnnouncement.php`
- Modify: `pages/VolumeHandler.php` (sections `files`, `announcement`), `templates/volumeSettings.tpl`, `mailables/ChapterInvitation.php` + `pages/ProposalHandler.php::send()` (`volumePageUrl`), `OmpCollectionManagerPlugin::registerMailable()`, `classes/EmailLogRepository.php` (`EVENT_ANNOUNCEMENT = 'volume_announcement'`), `emailTemplates.xml`, `locale/*/emails.po`, `locale/*/locale.po`

**Interfaces:**
- `VolumeAnnouncement extends Mailable` (traits like `ChapterInvitation`), template key `OCM_VOLUME_ANNOUNCEMENT`, constructor `(Context $context, string $authorName, string $bookTitle, string $announcement, string $volumePageUrl)`, data keys `authorName, bookTitle, announcement, volumePageUrl`.
- Files form: upload (`volumeFile` input + `label`), per row `label` update, `replace` (new upload for an existing row: add new core file, delete old), `delete`, up/down reorder. Extensions: `ChapterHandler::EXTENSIONS` + `csl`, `dotx`, `ott`. Stored under `contexts/{contextId}/ocm/volumes/{bookId}/` + `uniqid()` + ext via `app()->get('file')->add()`.
- Announcement form: `body` (textarea, plain text, rendered with `nl2br|escape`), `email` checkbox. Recipients from `AnnouncementRecipients::select()` over all chapter users of the book; `invited` = `EmailLogRepository` has an `EVENT_INVITATION` row for that chapter and recipient; `settled` = `ChapterRow::isSettled()`. Send one `VolumeAnnouncement` per selected entry with `Mailer::sendEditorApproved($mailable, [$author], EVENT_ANNOUNCEMENT, $bookId, $chapterId)`; `markEmailed()` if any sent. The checkbox label shows the recipient count.
- Email texts (en/de) for `emails.ocmVolumeAnnouncement.{name,subject,body}`; invitation body gains a paragraph with `{$volumePageUrl}`.

- [ ] **Step 1:** Mailable, template entry, `registerMailable()` pushes both classes.
- [ ] **Step 2:** Files section and handlers.
- [ ] **Step 3:** Announcement section and sending.
- [ ] **Step 4:** Invitation `volumePageUrl` (built from the recipient's link key) in `ProposalHandler::send()`.
- [ ] **Step 5: Verify:** upload a `.docx`, download it from the author page and preview; reject an `.exe`; publish an announcement with email → `ocm_email_log` has rows with event `volume_announcement`, none for chapters 1/2 if they have no invitation row, none for 4/13, one per distinct email; container log shows the mails (`dev/omp-dev.sh logs` equivalent for the branch container). Run `dev/omp-dev.sh test` again.
- [ ] **Step 6: Commit** `Add volume downloads and announcements`.

### Task 6: Fixture and documentation

**Files:**
- Modify: `dev/LifecycleFixture.php` (settings for *Rivers, Rights and Rules*: timeline of 6 milestones relative to load day with the chapter deadline = existing `deadline_default`, all guideline fields, `chicago-notes`, one small generated `.txt` download "Style sheet", one announcement), `docs/volume-editors.md` (section + screenshots `13-volume-page.png`, `14-volume-settings.png`), `docs/workflow.md` (actors table, data model, deadline rule, status row), `README.md` (quickstart row for the volume page)

- [ ] **Step 1:** Fixture additions using the Task 2 repositories; `--reset` covered by the `ProposalRepository::delete()` cascade (check the fixture's reset path uses it, else delete `ocm_volume_*` rows by book id there).
- [ ] **Step 2:** Reload fixtures in the branch container, take the two screenshots with Playwright at 1280 px width, save under `docs/images/volume-editors/`.
- [ ] **Step 3:** Docs updates.
- [ ] **Step 4: Verify:** `dev/omp-dev.sh test` green; `php -l` on all PHP files; `fixtures --reset` runs twice without error.
- [ ] **Step 5: Commit** `Fixture data and documentation for the volume page`.

## Dev container for this branch

The user's container `omp-collectionmanager` (port 8080) mounts the main checkout; leave it alone. Task 1 makes the container name overridable in `dev/omp-dev.sh` (`CONTAINER="${OMP_CONTAINER:-omp-collectionmanager}"`), so this branch runs its own from the worktree:

```sh
OMP_CONTAINER=omp-cm-vp OMP_PORT=8081 dev/omp-dev.sh up
OMP_CONTAINER=omp-cm-vp OMP_PORT=8081 dev/omp-dev.sh fixtures
```

Remove it with `OMP_CONTAINER=omp-cm-vp dev/omp-dev.sh down` when done.
