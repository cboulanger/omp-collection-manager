# Chapter Record, Author Messages and HTML Composer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On the chapter page, volume editors keep a permanent record per chapter (pasted emails and notes, plus every email sent from the page), write either an invitation or a general message per author in a formatted editor, and send invitations with short link texts.

**Architecture:**
- **Storage:** a new table `ocm_chapter_records` (schema 4) behind `ChapterRecordRepository`. It is append-only, and bodies are sanitized with `PKPString::stripUnsafeHtml`.
- **Composer:** the chapter page's composer becomes a `contenteditable` box posting HTML.
- **Pure helpers, with PHPUnit tests:**
  - the box rule (`EmailKind`);
  - inserting the note into HTML;
  - checking that the link is present;
  - merging the history.
- **New email:** a new mailable `ChapterMessage` and template `OCM_CHAPTER_MESSAGE`.

**Tech Stack:** PHP 8.2, OMP 3.6 (`Repo`, `DAORegistry`, Laravel `DB`/`Schema`, `PKPString`), Smarty, vanilla JS, PHPUnit via `dev/omp-dev.sh test`.

**Spec:** `docs/superpowers/specs/2026-12-03-chapter-record-design.md`

## Global Constraints

- Records are never updated or deleted. `ChapterRecordRepository` has no update or delete method.
- Every stored or sent HTML body goes through `PKP\core\PKPString::stripUnsafeHtml()` (OMP `allowed_html`). On display, record bodies are sanitized again in the handler before they are printed unescaped.
- The email log (`ocm_email_log`) remains the only source for "already invited" (`wasSent`). Records never feed it.
- Sending goes through `Mailer::sendEditorApproved()` with one author per click. The page handles its POSTs with POST, then a redirect (CSRF checked).
- Schema: `OcmSchemaMigration::SCHEMA_VERSION = 4`. `upgradeSchema()` installs the templates before `up()`, inside `if ($installed < 4)`:
  - `installEmailTemplates($file, [], 'OCM_CHAPTER_MESSAGE', true)`;
  - `installEmailTemplates($file, [], 'OCM_CHAPTER_INVITATION', false)`.
- Link texts:
  - en: `Open your chapter page`, `Read the volume page`;
  - de: `Ihre Kapitelseite öffnen`, `Die Bandseite lesen`.
- Message template:
  - subject en: `About your chapter "{$chapterTitle}"`; de: `Zu Ihrem Kapitel „{$chapterTitle}“`;
  - body: salutation paragraph, empty paragraph, a chapter-page link paragraph, then the signature `{$contextName}`.
- New locale keys in en and de, under the prefix `plugins.generic.ompCollectionManager.chapterAdmin.`.
- Every value printed by templates is escaped, including values passed to `{translate}` (`|escape`). Only sanitized record and email bodies are printed raw.
- Dev container for this branch: `OMP_CONTAINER=omp-cm-cr OMP_PORT=8083`. Ports 8080 to 8082 belong to others.

## Review Focus

1. Pasted HTML with `<script>`, `onerror=`, `javascript:` links, `<style>` or `<iframe>` → it is stored and shown without any of them, and the text survives. Test in Task 3, step 6.
2. An invitation whose box no longer contains the author's link → refused with `linkMissing`, nothing sent or recorded. `testHasLink*` in Task 1, plus Task 3, step 6.
3. Emails switched off → the record entry is written with `delivery = suppressed`, and the history says "not sent". Task 3, step 6.
4. A co-author who never answered, while the other author registered → that co-author still gets the invitation box. `testEmailKind*` in Task 1.
5. An empty title, or a body that is empty after sanitizing (for example only `<script>`) → error, nothing saved. Task 3, step 6.

---

### Task 1: Pure helpers with unit tests

**Files:**
- Create: `classes/chapterAdmin/EmailKind.php`
- Modify:
  - `classes/chapterAdmin/InvitationText.php`: add two methods; remove `toHtml` (its only caller goes away in Task 3);
  - `classes/chapterAdmin/ChapterHistory.php`.
- Test: `tests/Unit/EmailKindTest.php`, `tests/Unit/InvitationTextTest.php`, `tests/Unit/ChapterHistoryTest.php`

**Interfaces (Produces):**
- `EmailKind::for(bool $registered, bool $hasSubmission, bool $closed): string`. Returns `'invitation'` iff none of the three is true, otherwise `'message'`. Constants `EmailKind::INVITATION`, `EmailKind::MESSAGE`.
- `InvitationText::insertNoteHtml(string $html, string $note): string`:
  - `trim($note)` empty → `$html` unchanged;
  - otherwise `<p>` + `htmlspecialchars` of the note with `\n` → `<br>` + `</p>`, inserted right after the first `</p>`;
  - no `</p>` → appended.
- `InvitationText::hasLink(string $html, string $needle): bool`. True iff some `href` attribute value in `$html` contains `$needle`, after HTML-entity decoding.
- `ChapterHistory::build(array $logRows, array $chapterUsers, ?string $declinedAt, ?string $cancelledAt, array $records = []): array`:
  - each record row (fields `record_id`, `chapter_user_id`, `source`, `title`, `date_event`, `body`, `created_by`, `log_id`, `delivery`) becomes an entry: `['date' => date_event, 'event' => 'record', 'who' => '', 'sentBy' => created_by, 'suppressed' => delivery === 'suppressed', 'title' => title, 'body' => body, 'source' => source, 'chapterUserId' => ?int]`;
  - a log row whose `log_id` equals some record's `log_id` is left out;
  - all other entries gain `'title' => null, 'body' => null, 'source' => null, 'chapterUserId' => null`;
  - sorting is unchanged (newest first, entries without a date last).

- [ ] **Step 1: Write failing tests.**
  - `EmailKindTest`:
    - `testEmailKindInvitationOnlyBeforeAnswer`: `for(false,false,false)` === `'invitation'`; each single `true` → `'message'`.
    - `testEmailKindCoAuthorKeepsInvitation`: `for(false, false, false)` === `'invitation'` (documents the per-author rule).
  - `InvitationTextTest`:
    - `testInsertNoteHtml`: `insertNoteHtml('<p>Dear A,</p><p>Body</p>', " Sorry <b>\nreally ")` === `'<p>Dear A,</p><p>Sorry &lt;b&gt;<br>really</p><p>Body</p>'`.
    - `testInsertNoteHtmlEmpty`: unchanged for `"  "`.
    - `testInsertNoteHtmlWithoutParagraph`: `insertNoteHtml('Hi', 'N')` === `'Hi<p>N</p>'`.
    - `testHasLinkFindsHref`: `hasLink('<p><a href="https://x/chapter/abc123">Open</a></p>', 'abc123')` true.
    - `testHasLinkIgnoresText`: `hasLink('<p>https://x/chapter/abc123</p>', 'abc123')` false.
    - `testHasLinkDecodesEntities`: `hasLink('<a href="https://x/?a=1&amp;k=abc123">x</a>', 'a=1&k=abc123')` true.
    - Remove `testToHtml`, `testToHtmlEscapes`, `testToHtmlHandlesWindowsNewlines`, `testToHtmlLeavesTrailingPunctuationOutOfLinks`.
  - `ChapterHistoryTest`:
    - `testRecordReplacesItsLogRow`:
      - log rows: an invitation with `log_id` 5 (2026-12-04 10:00) and a reminder with `log_id` 6 (2027-03-17);
      - records: `log_id` 5, `source` `invitation`, `title` `Invitation sent: "X"`, `date_event` 2026-12-04 10:00:01;
      - plus one manual record (`log_id` null, `date_event` 2027-02-02 09:00, `title` `Email by author Feb 2nd`, `body` `<p>Hi</p>`);
      - expect events `['reminder','record','record']` with titles in that order `[null,'Email by author Feb 2nd','Invitation sent: "X"']`.
    - `testSuppressedRecord`: a record with `delivery` `suppressed` → `suppressed` true.
    - Existing tests keep passing; their log rows need a `log_id` field. Add `'log_id' => null` in the helper.
- [ ] **Step 2: Run, expect failures.** `dev/omp-dev.sh test --filter 'EmailKind|InvitationText|ChapterHistory'` → class/method not found, assertion failures.
- [ ] **Step 3: Implement** the four methods and the `build()` extension. `hasLink`: match `href\s*=\s*("|')(.*?)\1` (case-insensitive), `html_entity_decode` each value.
- [ ] **Step 4: Run the whole suite.** `dev/omp-dev.sh test` → OK.
- [ ] **Step 5: Commit** `Add helpers for the email box, HTML note, link check and the record in the history`.

### Task 2: Storage, templates, mailable, Mailer log ID

**Files:**
- Modify:
  - `OcmSchemaMigration.php`: `SCHEMA_VERSION = 4`; new `createRecordTable()` called in `up()` after `createVolumeTables()`;
  - `OmpCollectionManagerPlugin.php`: `upgradeSchema()` block for `< 4`; register `ChapterMessage` where `ChapterInvitation` is pushed to the mailables list;
  - `emailTemplates.xml`, `locale/en/emails.po`, `locale/de/emails.po`;
  - `classes/Mailer.php`, `classes/EmailLogRepository.php`.
- Create: `classes/ChapterRecordRepository.php`, `mailables/ChapterMessage.php`

**Interfaces (Produces):**
- Table `ocm_chapter_records`:
  - `record_id` bigint autoincrement PK;
  - `chapter_id` bigint, index `ocm_chapter_records_chapter`;
  - `chapter_user_id` bigint nullable;
  - `source` string(16);
  - `title` string(255);
  - `date_event` datetime;
  - `body` mediumText;
  - `log_id` bigint nullable;
  - `delivery` string(16) nullable;
  - `created_by` bigint;
  - `date_created` datetime.

  Created only if `!Schema::hasTable(...)`.
- `ChapterRecordRepository`:
  - constants `SOURCE_INVITATION='invitation'`, `SOURCE_MESSAGE='message'`, `SOURCE_MANUAL='manual'`;
  - `add(int $chapterId, ?int $chapterUserId, string $source, string $title, string $dateEvent, string $bodyHtml, int $createdBy, ?int $logId = null, ?string $delivery = null): int`. Sanitizes `$bodyHtml` with `PKPString::stripUnsafeHtml`, cuts `$title` to 255 with `mb_substr`, and sets `date_created` to now;
  - `getForChapter(int $chapterId): array` (objects, ordered by `date_event`, `record_id`).
- `EmailLogRepository::EVENT_MESSAGE = 'chapter_message'`. `ChapterHistory::LOG_EVENTS` gets `'chapter_message' => 'message'`.
- `Mailer::lastLogId(): ?int`: the ID of the last log row written by the last `dispatch()`.
- `mailables/ChapterMessage`:
  - like `ChapterInvitation`: template key `OCM_CHAPTER_MESSAGE`, name/description keys `mailable.ocmChapterMessage.*`;
  - constructor `(Context $context, string $authorName, string $chapterTitle, string $chapterUrl)`;
  - data `authorName`, `chapterTitle` (via `MailText::plain`), `chapterUrl`.
- Invitation body (en/de): the two `<a href="{$x}">{$x}</a>` become link texts (Global Constraints).

- [ ] **Step 1: Schema and repository.** `podman run --rm --entrypoint "" -v "$PWD:/plugin:ro" localhost/omp-collectionmanager:3.6 php -l` on every changed PHP file → no syntax errors.
- [ ] **Step 2: Templates, mailable, Mailer.** Lint again. The `.po` strings follow the existing invitation entries' format.
- [ ] **Step 3: Verify in a fresh container.**
  1. `OMP_CONTAINER=omp-cm-cr OMP_PORT=8083 dev/omp-dev.sh up && … fixtures`.
  2. `podman exec omp-cm-cr mysql -uomp -pomp omp -e "show tables like 'ocm_chapter_records'; select setting_value from plugin_settings where setting_name='schemaVersion'"` → table present, `4`.
  3. Upgrade path:
     - `update plugin_settings set setting_value='3' where setting_name='schemaVersion'`, `drop table ocm_chapter_records`;
     - load any page;
     - the table is back, version `4`, and `email_templates_default_data` holds `OCM_CHAPTER_MESSAGE` and the invitation body contains `Open your chapter page`.
- [ ] **Step 4: Suite.** `dev/omp-dev.sh test` → OK.
- [ ] **Step 5: Commit** `Add the chapter record table, the message email and short links in the invitation`.

### Task 3: Chapter page: HTML composer, message box, record

**Files:** Modify `pages/ChapterAdminHandler.php`, `templates/chapterAdmin.tpl`, `css/editor.css`, `locale/en/locale.po`, `locale/de/locale.po`.

**Interfaces:**
- Consumes: Tasks 1 and 2.
- Produces:
  - op `OP_RECORD = 'chapterAdminRecord'`, added to `OPS`;
  - `chapterAdminSend` takes a POST field `kind` (`invitation`|`message`);
  - per-author view data gains `kind` (default from `EmailKind::for`), `invitation` and `message` (each `['subject' => string, 'html' => string]`).

- [ ] **Step 1: Composer data.**
  - For each author, build both compositions:
    - **invitation:** subject = `toPlainText(fill(subject))`; html = `insertNoteHtml(stripUnsafeHtml(fill(body)), note)`;
    - **message:** the same from `OCM_CHAPTER_MESSAGE` with a `ChapterMessage`, and no note.
  - `kind` defaults to `EmailKind::for($chapterUser->isRegistered(), (bool) $row->chapterSubmissionId, (bool) $row->state?->isClosed())`. `?kind=<chapterUserId>:<kind>` in the URL overrides it for that author (the switch link).
  - `blocked`:
    - invitation: as today (closed, no email, no deadline);
    - message: only `noEmail`.
- [ ] **Step 2: Send.** `chapterAdminSend`, as today, plus:
  - read `kind`;
  - HTML = `stripUnsafeHtml(body)`; empty after `strip_tags` → `empty`;
  - invitation:
    - `blockedReason` as today;
    - `!InvitationText::hasLink($html, $chapterUser->linkKey)` → `linkMissing`;
    - event `EVENT_INVITATION`;
  - message: only `noEmail`; event `EVENT_MESSAGE`; mailable `ChapterMessage`.
  - After `sendEditorApproved()`, add a record entry:
    - source `invitation` or `message`;
    - title `__('…chapterAdmin.record.sentTitle.' . kind, ['subject' => $subject])`. en: `Invitation sent: "{$subject}"` / `Message sent: "{$subject}"`;
    - date now, body `$html`, `created_by` = user;
    - `log_id = $mailer->lastLogId()`;
    - delivery `suppressed` if `Mailer::emailsSuppressed`, else `sent`.

    If `Mail::send` throws, no entry is written, because the exception propagates before `add`.
  - "Then open the next chapter" (`allInvited`) applies to invitations only.
- [ ] **Step 3: Record op.** `chapterAdminRecord` (POST + CSRF + `chapterContext`). Fields:
  - `title`: trim; empty → error `recordTitle`;
  - `dateEvent`: `Y-m-d\TH:i` from `<input type="datetime-local">`; invalid → error `recordDate`; stored as `Y-m-d H:i:00`;
  - `chapterUserId`: optional, must belong to the chapter, else null;
  - `body`: sanitized; empty text → error `recordEmpty`.

  `add(..., SOURCE_MANUAL, ...)`, then redirect `saved=record`.
- [ ] **Step 4: Template.**
  - **Composer:**
    - per author one form, with `kind` hidden;
    - subject input;
    - `<div class="ocm-editor" contenteditable="true">{$composition.html}</div>` (sanitized, printed raw) plus `<input type="hidden" name="body">`, filled on submit by `form.onsubmit = … body.value = editor.innerHTML`;
    - heading "Invitation email" / "Message to the author";
    - the switch link (`?kind=<id>:message` or `:invitation`);
    - button "Send invitation" / "Send again" / "Send message".
  - **History:**
    - "Add to record" `<details>` with a form: title, `datetime-local` (default now), author select if more than one, `contenteditable` text box plus hidden `body`;
    - record entries: `<details><summary>date · title · by sender{if suppressed} · not sent{/if}</summary><div class="ocm-record-body">{$entry.body}</div></details>`. `body` is re-sanitized in the handler, so it is printed raw; everything else is escaped.
  - **Locale keys:**
    - `chapterAdmin.message`, `chapterAdmin.sendMessage`;
    - `chapterAdmin.switchToMessage`, `chapterAdmin.switchToInvitation`;
    - `chapterAdmin.record.add`, `.title`, `.date`, `.author`, `.text`, `.save`, `.hint`;
    - `chapterAdmin.record.sentTitle.invitation`, `.sentTitle.message`;
    - `chapterAdmin.saved.record`;
    - `chapterAdmin.error.linkMissing`, `.recordTitle`, `.recordDate`, `.recordEmpty`;
    - `chapterAdmin.history.record`, `history.message`;
    - `chapterAdmin.textHint` updated (the formatted box; links can be edited).
  - **CSS:** `.ocm-editor` (border, min-height 18em, padding, overflow auto); `.ocm-record-body` (border-left, padding, max-height 30em, overflow auto).
- [ ] **Step 5: Lint and suite.** `php -l` on the handler; `dev/omp-dev.sh test` → OK.
- [ ] **Step 6: Verify in `omp-cm-cr` (8083), logged in as `fxvoled` / `ompfixture`:**
  1. Chapter 1 (invited) shows the invitation box with "Open your chapter page" as a link.
  2. Chapter 3 (registered) shows the message box.
  3. The switch link changes the box.
  4. Send a message to chapter 3: the dev mail log (`/var/www/files/logs/app-*.log`) shows the HTML with the link text; the history shows one entry "Message sent: …" whose body opens; the email-log row is hidden.
  5. Send an invitation to chapter 1 after deleting the link from the body: POST the body without the href → `error=linkMissing`, no new log or record rows.
  6. Add to record:
     - a body `<p>Hi</p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">x</a><iframe src=//e></iframe>`, title `Email by author Feb 2nd`, date 2027-02-02T09:00;
     - stored and displayed without script, `onerror`, `javascript:` or `iframe`, and "Hi" kept;
     - sorted by that date.
  7. Empty title → `recordTitle`; body `<script>x</script>` only → `recordEmpty`; nothing saved (row count unchanged).
  8. Emails switched off (via `PluginSettingsDAO` from a CLI script, as in the last branch) → the message is recorded with "not sent".
  9. A chapter author (`fxch03`) posting `chapterAdminRecord` → no access, nothing saved.
- [ ] **Step 7: Commit** `Chapter page: message box, formatted composer, and the chapter record`.

### Task 4: Documentation

**Files:** `docs/volume-editors.md`.

- [ ] **Step 1:**
  - In "Writing to an author":
    - the formatted box and the short links;
    - invitation versus message, and the switch link;
    - "Add to record" (title, date for sorting, paste);
    - entries can't be changed afterwards; correct a mistake with a new entry;
    - sent emails are recorded with their text.
  - Under "Emails", the new "Chapter message" template.
- [ ] **Step 2: Commit** `Document the chapter record and author messages`.
