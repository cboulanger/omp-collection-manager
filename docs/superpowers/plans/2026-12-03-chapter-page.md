# Chapter Page for Volume Editors Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every card on the chapters board opens a chapter page where a volume editor sees the chapter's history and deadline and writes, sends and resends an individual invitation to each author.

**Architecture:** A new `ChapterAdminHandler`, which extends `VolumeHandler` to reuse access, layout and messages. It serves a Smarty page, `chapterAdmin.tpl`, and three POST ops. Pure logic sits in dependency-free classes under `classes/chapterAdmin/`, with PHPUnit tests:
- the invitation text: fill, note, plain-text and HTML conversion;
- the history list;
- the effective deadline.

`Mailer::sendEditorApproved()` gets an optional subject/body override.

**Tech Stack:** PHP 8.2, OMP 3.6 (`Repo`, `DAORegistry`, Laravel `DB`), Smarty, PHPUnit via `dev/omp-dev.sh test`.

**Spec:** `docs/superpowers/specs/2026-12-03-chapter-page-design.md`

**Base:** branch `chapter-page` sits on `worktree-volume-page` (session `omp-collection-manager-f5`, not merged yet). That branch provides:
- `tests/` and `dev/omp-dev.sh test`;
- `classes/volume/DeadlineFollow`;
- `classes/volume/VolumeAccess`;
- `ChapterInvitation`'s 6th constructor argument, `$volumePageUrl`.

If that branch changes, rebase onto it.

## Global Constraints

- Every author email goes through `Mailer::sendEditorApproved()`, one author per click, event `EmailLogRepository::EVENT_INVITATION`.
- No schema change. The shared note is the plugin setting `invitationNote.<proposalId>` (type `string`) of the press.
- Don't change: the `ChapterInvitation` constructor, `ProposalHandler::send()`, `emailTemplates.xml`, `locale/*/emails.po`. Session f5 owns them.
- "Follows the volume deadline" is `DeadlineFollow::follows($chapterDeadline, $proposal->deadlineDefault)`. Don't re-implement it.
- Access is `VolumeAccess::manageable($request, $bookSubmissionId)`, through `VolumeHandler::proposalFor()`. Volume editors and press managers have access, and only for books of the current press in a collection phase.
- The page never requests the one-click link. It only displays it.
- Every POST checks `$request->isPost() && $request->checkCSRF()` and ends in a redirect, so a reload doesn't send again.
- Locale keys go in both `locale/en/locale.po` and `locale/de/locale.po`, prefix `plugins.generic.ompCollectionManager.chapterAdmin.`.
- PHP style: 4 spaces, file header block like the existing files.

## Review Focus

1. A chapter ID from another press or book, or a non-volume-editor, opens the page or posts. Expect the "no access" message and nothing sent. Test in Task 3, step 5; Task 4, step 4.
2. A tampered `chapterUserId` that belongs to another chapter is posted to send. Expect a rejection and nothing sent. Test in Task 4, step 4.
3. Sending with no effective deadline, a closed chapter, or an author without email. Expect the page to show the reason and the server to refuse even if the button is forced. `InvitationText`/`canSend` test in Task 1, plus Task 4, step 4.
4. A note or edited text containing `<script>` or `&`. Expect the email to show it as literal text, escaped. Test `testToHtmlEscapes` in Task 1.
5. Emails suppressed for the press. Expect the notice "logged only", the history to show the entry as suppressed without a date, and "Send again" not shown as sent. Test `testSuppressedEntry` in Task 1, plus Task 4, step 4.

---

### Task 1: Pure helpers with unit tests

**Files:**
- Create: `classes/chapterAdmin/InvitationText.php`, `classes/chapterAdmin/ChapterHistory.php`, `classes/chapterAdmin/ChapterDeadline.php`
- Test: `tests/Unit/InvitationTextTest.php`, `tests/Unit/ChapterHistoryTest.php`, `tests/Unit/ChapterDeadlineTest.php`

**Interfaces (Produces):**
- `InvitationText::fill(string $template, array $vars): string`: replaces `{$name}` for each key; unknown placeholders stay.
- `InvitationText::toPlainText(string $html): string`:
  - `<br>` → `\n`; `</p>` and `<p>` boundaries → blank line;
  - `<a href="x">x</a>` → `x`; other tags are stripped;
  - entities decoded; trimmed; at most one blank line in a row.
- `InvitationText::insertNote(string $text, string $note): string`:
  - inserts `trim($note)` as its own paragraph after the first paragraph (the salutation);
  - an empty note returns `$text` unchanged;
  - text without a blank line → note appended at the end.
- `InvitationText::toHtml(string $text): string`:
  - `htmlspecialchars` first;
  - paragraphs on blank lines → `<p>…</p>`; single `\n` → `<br>`;
  - `https?://\S+` → `<a href="…">…</a>`.
- `ChapterHistory::build(array $logRows, array $chapterUsers, ?string $declinedAt, ?string $cancelledAt): array`. Returns a list of `['date' => ?string, 'event' => string, 'who' => string, 'suppressed' => bool]`, newest first, entries without a date last.
  - `event` ∈ `invitation`, `reminder`, `declined`, `cancelled` (from log rows, mapped from the `EVENT_*` values), and `linkCreated` (`dateInvited`), `opened` (`dateFirstOpened`), `registered` (`dateRegistered`), `declinedState`, `cancelledState`.
  - `who`:
    - log rows: the `recipient`;
    - chapter-user events: `''`.
    - The sender is resolved later in the handler, from `sent_by`, which `build()` passes through as `'sentBy' => ?int`.
- `ChapterDeadline::effective(?string $own, ?string $volume): ?string`: `$own` if non-empty, else `$volume` if non-empty, else `null`.
- `ChapterDeadline::isOwn(?string $own, ?string $volume): bool` = `!DeadlineFollow::follows($own, $volume)`.

- [ ] **Step 1: Write the failing tests.**
  - `InvitationTextTest`:
    - `testFillReplacesKnownAndKeepsUnknown`: `fill('Dear {$authorName}, {$x}', ['authorName'=>'Ann'])` === `'Dear Ann, {$x}'`.
    - `testToPlainText`: `'<p>Dear Ann,</p><p>Line1<br>Line2 <a href="https://e.org/a">https://e.org/a</a> &amp; co</p>'` → `"Dear Ann,\n\nLine1\nLine2 https://e.org/a & co"`.
    - `testInsertNoteAfterSalutation`: `insertNote("Dear Ann,\n\nBody", " Sorry. ")` === `"Dear Ann,\n\nSorry.\n\nBody"`.
    - `testInsertEmptyNote`: unchanged.
    - `testInsertNoteWithoutParagraphs`: `insertNote("Hi", "N")` === `"Hi\n\nN"`.
    - `testToHtml`: `"Dear Ann,\n\nA\nB https://e.org/x"` === `'<p>Dear Ann,</p><p>A<br>B <a href="https://e.org/x">https://e.org/x</a></p>'`.
    - `testToHtmlEscapes`: `"<script>&"` → `'<p>&lt;script&gt;&amp;</p>'`.
  - `ChapterHistoryTest`:
    - `testMergesAndSortsNewestFirst`:
      - log rows (stdClass with `event`, `recipient`, `sent_by`, `date_sent`, `suppressed`): invitation 2026-12-04 10:00 and reminder 2027-03-17;
      - a `ChapterUser` with `dateInvited` 2026-12-02, `dateFirstOpened` 2026-12-10, `dateRegistered` null;
      - expect events `[reminder, opened, invitation, linkCreated]`.
    - `testSuppressedEntry`: a row with `suppressed=1`, `date_sent=null` → one entry `suppressed=true`, `date=null`, placed last.
  - `ChapterDeadlineTest`:
    - `effective(null,'2027-03-31')` → `'2027-03-31'`;
    - `effective('2027-04-30','2027-03-31')` → `'2027-04-30'`;
    - `effective('', null)` → null;
    - `isOwn('2027-03-31','2027-03-31')` false, `isOwn('2027-04-30','2027-03-31')` true, `isOwn(null,'2027-03-31')` false.

- [ ] **Step 2: Run, expect failures (classes missing).** `dev/omp-dev.sh test --filter 'InvitationText|ChapterHistory|ChapterDeadline'` from the worktree root. Expected: errors "Class … not found".
- [ ] **Step 3: Implement the three classes**, namespace `APP\plugins\generic\ompCollectionManager\classes\chapterAdmin`, no OMP dependencies. `ChapterHistory` takes `ChapterUser` objects (plain class). It must not touch the DB.
- [ ] **Step 4: Run the whole suite.** `dev/omp-dev.sh test`. Expected: all tests pass, including f5's.
- [ ] **Step 5: Commit** `Add text, history and deadline helpers for the chapter page`.

### Task 2: Mailer subject/body override

**Files:** Modify `classes/Mailer.php` (`sendEditorApproved`, `dispatch`).

**Interfaces (Produces):** `sendEditorApproved(Mailable $mailable, array $recipients, string $event, ?int $submissionId = null, ?int $chapterId = null, ?string $subject = null, ?string $bodyHtml = null): int`. When `$subject`/`$bodyHtml` are non-null, they replace the template's subject and body. The template must still exist; if it doesn't, the current fallback (logged as suppressed) applies. Logging is unchanged.

- [ ] **Step 1: Add the two trailing parameters** and pass them through `dispatch()`. In `dispatch()`, use `$subject ?? template subject` and `$bodyHtml ?? template body`. `sendAutomaticReminder` is unchanged.
- [ ] **Step 2: Lint.** `podman run --rm --entrypoint "" -v "$PWD:/plugin:ro" localhost/omp-collectionmanager:3.6 php -l /plugin/classes/Mailer.php`. Expected: "No syntax errors".
- [ ] **Step 3: Check that the callers are unaffected.** `grep -rn "sendEditorApproved(" classes pages`. Every existing call has ≤ 5 arguments.
- [ ] **Step 4: Commit** `Let editor-approved emails carry an edited subject and text`.

### Task 3: Chapter page (view and deadline)

**Files:**
- Create: `pages/ChapterAdminHandler.php`, `templates/chapterAdmin.tpl`
- Modify:
  - `OmpCollectionManagerPlugin.php`: routing, near line 219; add `in_array($op, ChapterAdminHandler::OPS, true) => new ChapterAdminHandler($this),` **before** the `VolumeHandler` line;
  - `css/editor.css`;
  - `locale/en/locale.po`, `locale/de/locale.po`.

**Interfaces:**
- Consumes: Task 1 classes; `VolumeHandler::proposalFor/show/message`; `VolumeOverview::chapters(Proposal): ChapterRow[]` (ordered by `number`); `ChapterUserRepository::getForChapter`; `ChapterStateRepository::{getByChapterId,create,setDeadline}`; `EmailLogRepository::getForChapter`; `ChapterSubmissionRepository`.
- Produces:
  - `class ChapterAdminHandler extends VolumeHandler`;
  - `OP_PAGE='chapterAdmin'`, `OP_SEND='chapterAdminSend'`, `OP_DEADLINE='chapterAdminDeadline'`, `OP_NOTE='invitationNote'`, `OPS=[…all four]`;
  - `protected function chapterContext($request, int $chapterId): ?array` returns `['proposal'=>Proposal,'row'=>ChapterRow,'rows'=>ChapterRow[]]` or null. The proposal is found via `ocm_proposed_chapters.chapter_id` → `proposal_id` → `proposalFor($request, $proposal->submissionId)`;
  - `public static function noteSettingName(int $proposalId): string` = `'invitationNote.' . $proposalId`.

- [ ] **Step 1: `chapterAdmin($args, $request)`** (GET, `$args[0]` = chapterId). If `chapterContext()` returns null → `message(…'volume.noAccess')`. Assign:
  - breadcrumb and board URL (`VolumeHandler::OP_BOARD`, book id);
  - number, title, status label and tone (reuse `card()` output for the row);
  - prev/next URLs (neighbouring rows);
  - `authors`: per chapter user, name, email, registered date, `linkUrl` (only if not registered), "invited before" flag = `wasSent(EVENT_INVITATION, chapterId, email)`;
  - `deadline` (effective), `deadlineOwn` (bool), `volumeDeadline`;
  - `history` from `ChapterHistory::build` with sender names resolved (`Repo::user()->get(sentBy)?->getFullName()`);
  - `workflowUrl`, if a chapter submission exists: `Repo::submission()->getWorkflowUrlByUserRoles`;
  - the composer data (Task 4 adds sending; here, only render it);
  - `notice` from `$request->getUserVar('sent'|'saved'|'error')`.
- [ ] **Step 2: Composer pre-fill**, one per author, keyed by `chapterUserId`.
  1. Build `new ChapterInvitation($context, name, title, formattedDeadline, chapterUrl, volumePageUrl)`. `chapterUrl` and `volumePageUrl` are built exactly as `ProposalHandler::send()` builds them.
  2. `setData($locale)`; vars = `$mailable->viewData`.
  3. Template = `Repo::emailTemplate()->getByKey($contextId, ChapterInvitation::getEmailTemplateKey())`.
  4. subject = `fill(localized subject, vars)`.
  5. text = `insertNote(toPlainText(fill(localized body, vars)), note setting)`.

  The deadline is formatted with Carbon `isoFormat('LL')` in the UI locale; an empty string if there is no deadline.
- [ ] **Step 3: `chapterAdminDeadline`** (POST: `chapterId`, `deadline` `Y-m-d` or empty).
  - Validate with `DateTime::createFromFormat('Y-m-d')`; invalid → redirect `error=deadline`.
  - Create the state if it's missing; `setDeadline($state, $value ?: null)`.
  - Redirect to the page with `saved=deadline`.
- [ ] **Step 4: Template `chapterAdmin.tpl`**, extending `layouts/backend.tpl`, two columns as in the approved mockup:
  - left: Authors, Deadline (form), One-click link (readonly input + copy button using `navigator.clipboard`), History;
  - right: composer (Task 4 wires the form).
  - CSS goes in `css/editor.css` under `.ocm-chapter-admin`.
- [ ] **Step 5: Verify in your own dev container** (not port 8080/8081, which belong to other sessions):
  1. `OMP_CONTAINER=omp-cm-cp OMP_PORT=8082 dev/omp-dev.sh up && OMP_CONTAINER=omp-cm-cp OMP_PORT=8082 dev/omp-dev.sh fixtures`.
  2. Log in as `fxvoled` / `ompfixture`. Open `http://localhost:8082/index.php/test/en/ompCollectionManager/chapterAdmin/<id>` for:
     - an uninvited chapter;
     - an opened one;
     - a registered one;
     - an uploaded one (Workflow link shown).
  3. Set and clear an own deadline; the label switches between own and follows.
  4. As a user who is not a volume editor of the book, the page shows "no access".

  Find chapter IDs with: `podman exec omp-cm-cp mysql -uomp -pomp omp -e "select pc.chapter_id, pc.proposal_id, st.contribution from ocm_proposed_chapters pc left join ocm_chapter_state st using(chapter_id)"`.
- [ ] **Step 6: Commit** `Add the chapter page for volume editors`.

### Task 4: Sending, and the shared note

**Files:** Modify `pages/ChapterAdminHandler.php`, `templates/chapterAdmin.tpl`, `templates/volume.tpl`, `pages/VolumeHandler.php` (`card()`, `volume()`), locale files.

**Interfaces:** Consumes Task 2's override and Task 3's `chapterContext()` and `noteSettingName()`.

- [ ] **Step 1: `chapterAdminSend`** (POST: `chapterId`, `chapterUserId`, `subject`, `body`, `next` checkbox).
  - Reject with a redirect `error=…` (nothing sent) if:
    - there is no access;
    - the `chapterUserId` doesn't belong to `chapterId`;
    - the author is missing or has no email;
    - the chapter is closed (`$state?->isClosed()`);
    - the effective deadline is null;
    - the subject or body is empty after trim.
  - Otherwise: `(new Mailer($contextId, $userId))->sendEditorApproved($mailable, [$author], EVENT_INVITATION, $bookId, $chapterId, trim($subject), InvitationText::toHtml(trim($body)))`, with the mailable built as in Task 3, step 2.
  - Redirect: to the next chapter if `next` is set and one exists, otherwise to the same page. Add `sent=<name>` and `suppressed=1` if `Mailer::emailsSuppressed`.
- [ ] **Step 2: Composer form.**
  - Recipient select if there are several authors; switching shows that author's pre-filled block (plain show/hide by `chapterUserId`).
  - Button text: "Send invitation", or "Send again" when the author was invited before.
  - Disabled with the reason shown when the server-side checks would fail.
  - Notices for `sent`, `suppressed`, `error`.
- [ ] **Step 3: Board.**
  - `card()` gets `'adminUrl' => $request->url(null, PAGE, ChapterAdminHandler::OP_PAGE, [$row->chapterId])`; drop `workflowUrl` from the card.
  - `volume.tpl`: the card title always links to `adminUrl`.
  - A folded `<details>` box "Note for invitations" in the board header: textarea plus save. It posts to `invitationNote` (`proposalId`, `note`), which saves the plugin setting (max 5000 chars; empty deletes it) and redirects to the board with `noteSaved=1`.
  - Volume editors and managers see the box (same access as the board).
- [ ] **Step 4: Verify in `omp-cm-cp`:**
  1. Write a note on the board. A chapter's composer shows it after the salutation.
  2. Send to one author: the dev mail log (`podman exec omp-cm-cp tail -50 /var/log/apache2/error.log` or the container's configured mail log) shows the edited subject and text with a clickable link, and `<script>` typed in the text arrives escaped.
  3. The history shows "Invitation sent", and the button now reads "Send again".
  4. The board's "Send N invitations" count dropped by one.
  5. Reloading after a send doesn't send again.
  6. With "then open the next chapter", you land on the next chapter.
  7. Rejections:
     - a forged POST with another chapter's `chapterUserId` (use curl with the session cookie and CSRF token) → error, and no new `ocm_email_log` row;
     - the same for a chapter with no deadline and for a non-volume-editor.
  8. Turn emails off (plugin setting `emailsSuppressed`=1) → notice "logged only", and the history entry is marked suppressed.
- [ ] **Step 5: Commit** `Send individual invitations from the chapter page, with a shared note`.

### Task 5: Documentation

**Files:** Modify `docs/volume-editors.md`, plus the German version if one exists next to it.

- [ ] **Step 1:**
  - In the board section, the card titles now open the chapter page.
  - New section "Writing to an author": the composer, the shared note on the board, "Send again", the deadline box, and why not to open the one-click link.
  - Mention that the board's bulk button sends the template without the note.
- [ ] **Step 2: Commit** `Document the chapter page for volume editors`.
