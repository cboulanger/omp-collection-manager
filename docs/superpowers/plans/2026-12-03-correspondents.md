# Correspondence list and sender signature Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Each book gets a list of the people who share the correspondence with its chapter authors.
- Individually sent emails to authors Cc that list (minus the sender).
- Every author email has list plus sender as Reply-To.
- The plugin's templates are signed by the sender.

**Architecture:**
- `classes/Correspondents.php` holds the list (stored as the book setting `correspondents`) and a pure rule that turns list, sender and To into Cc and Reply-To.
- `Mailer` applies the rule to the plugin's own emails.
- `ChapterEmailPolicy` applies it to OMP's emails to chapter authors.
- A new "Correspondence" section on the book's settings page edits the list.

**Tech Stack:** OMP 3.6 plugin, PHP 8.2, Smarty, Laravel DB/Mail (Symfony Mime), PHPUnit via `dev/omp-dev.sh test`.

**Spec:** `docs/superpowers/specs/2026-12-03-correspondents-design.md`

## Global Constraints

- **Senders.** Never change the From address of any email. Only Cc and Reply-To are set. The SMTP sender is `omp@panya.de`, and production has `force_default_envelope_sender`, `default_envelope_sender` and `force_dmarc_compliant_from` all set.
- **Cc only on individual emails:**
  - with Cc: `ChapterAdminHandler::chapterAdminSend`, and OMP's own emails to a chapter author;
  - without Cc (Reply-To only): board invitations (`ProposalHandler`), `AnnouncementSender`, `sendAutomaticReminder`.
- **Cc** = list minus the sender minus anyone in To.
- **Reply-To** = list plus the sender, without duplicates. If the list is empty, there is no Cc and Reply-To is left to OMP.
- **Addresses** are compared lower-cased.
- **The stored setting `correspondents`:**
  - no row → the book's volume editors (`VolumeEditors::forBook`);
  - `none` → empty;
  - otherwise comma-separated user IDs.
- **At send time** only users who exist, aren't disabled, and are a volume editor of the book or a press manager of the press count.
- **OMP emails** (`ChapterEmailPolicy`):
  - the rule applies only if the logged-in sender is a volume editor of the book or a press manager, and To holds a chapter author;
  - otherwise all Cc/Bcc are removed, as today.
  - Chapter authors = authors assigned to the chapter submission plus the chapter's contributors with an email address.
- **The email log** is unchanged: one row per To recipient. Cc recipients aren't logged.
- **Templates** end with `<p>Kind regards,</p>{$signature}` (de: `<p>Mit freundlichen Grüßen</p>{$signature}`). This applies to `OCM_CHAPTER_INVITATION`, `OCM_CHAPTER_MESSAGE` and `OCM_VOLUME_ANNOUNCEMENT`.
- **Schema 5** reinstalls those three defaults with `installEmailTemplates(..., false)`. Press-edited templates are kept.
- **New locale keys** in en and de.

## Review Focus

1. **The sender isn't on the list** (a press manager writes). The sender must be in Reply-To, and the whole list in Cc. Covered by `testSenderNotOnListIsInReplyTo` in Task 1 and the Task 3 container check.
2. **Production's anti-spoofing setting adds the press address to Reply-To** (`force_dmarc_compliant_from` on). Reply-To must hold only list plus sender. Covered by the Task 6 container check with the three settings on.
3. **An author writes to a co-author in a discussion.** There must be no list Cc, and the co-author's Cc is still removed. Covered by `testSenderQualifies*` in Task 1 and the Task 3 container check.
4. **A list member lost their role, or the list was saved empty.** Nobody outside the role set gets mail, and an empty list falls back to OMP's default. Covered by `testParse*` in Task 1 and the Task 5 container check.
5. **The same address appears twice** (sender on the list; an address in mixed case; a list member who is also the To). There must be no duplicate headers and no copy to oneself. Covered by `testDuplicatesAndCase` and `testToExcludedFromCc` in Task 1.

---

### Task 1: The list and the address rule

**Files:**
- Create: `classes/Correspondents.php`
- Modify: `classes/volume/VolumeSettingsRepository.php` (add `'correspondents'` to `KEYS`)
- Test: `tests/Unit/CorrespondentsTest.php`

**Interfaces:**
- Produces:
  - `Correspondents::NONE = 'none'`;
  - `Correspondents::parse(?string $stored): ?array` returns null for "not set" (no row or `''`), `[]` for `none`, otherwise `int[]` IDs (unique, > 0);
  - `Correspondents::addresses(array $list, ?array $sender, array $toEmails, bool $withCc): array{cc: array<array{email:string,name:string}>, replyTo: array<array{email:string,name:string}>}`. `$list` and `$sender` are `['email' => ..., 'name' => ...]`;
  - `Correspondents::senderQualifies(?int $senderId, array $candidateIds): bool`;
  - `(new Correspondents())->forBook(int $bookId, int $contextId): array<array{id:int,email:string,name:string}>`, the effective list after the role filter;
  - `(new Correspondents())->candidates(int $bookId, int $contextId): array<array{id:int,email:string,name:string,role:string,selected:bool}>`. `role` is `volumeEditor` or `manager`; volume editor wins when someone is both;
  - `(new Correspondents())->candidateIds(int $bookId, int $contextId): int[]`.
- Press managers: users with `Role::ROLE_ID_MANAGER` in the context (`Repo::user()->getCollector()->filterByRoleIds([...])->filterByContextIds([...])`). Users that are disabled are skipped.

- [ ] **Step 1: Write the failing tests** in `tests/Unit/CorrespondentsTest.php`:
  - `testParseNotSet`: `parse(null)` and `parse('')` → `null`.
  - `testParseNone`: `parse('none')` → `[]`.
  - `testParseIds`: `parse('3, 5,3,x,0')` → `[3, 5]`.
  - `testCcExcludesSender`:
    - list A, B, C, sender B, To `author@x` → cc emails `[a, c]`;
    - replyTo emails `[a, b, c]`.
  - `testSenderNotOnListIsInReplyTo`: list A, B, sender M → cc `[a, b]`, replyTo `[a, b, m]`.
  - `testToExcludedFromCc`: list A, B, sender A, To `[B@X.org]` (mixed case of b) → cc `[]`, replyTo `[a, b]`.
  - `testDuplicatesAndCase`: list `A@x.org`, `a@x.org`, B, sender `a@X.org` → cc `[b]`, replyTo has a once and b.
  - `testNoCcMode`: `withCc=false` → cc `[]`, replyTo unchanged.
  - `testEmptyList`: `[]` list, any sender → cc `[]`, replyTo `[]`.
  - `testNoSender`: sender null, list A → cc `[a]` (with Cc), replyTo `[a]`.
  - `testSenderQualifies`: `senderQualifies(4, [3, 4])` true; `senderQualifies(9, [3, 4])` false; `senderQualifies(null, [3])` false.
- [ ] **Step 2: Run** `OMP_CONTAINER=omp-cm-co dev/omp-dev.sh test`. Expected: errors, class not found.
- [ ] **Step 3: Implement `classes/Correspondents.php`.** The pure static methods, then `forBook` / `candidates` / `candidateIds` using `VolumeSettingsRepository::get($bookId, 'correspondents')`, `VolumeEditors::forBook`, and the manager collector. In `addresses`, the email of each result entry is as given (first spelling wins); comparison is lower-case.
- [ ] **Step 4: Run** the suite. Expected: OK.
- [ ] **Step 5: Commit** "Add the correspondence list and its address rule".

### Task 2: Plugin emails get Cc and Reply-To, reminders don't crash

**Files:**
- Modify:
  - `classes/Mailer.php`;
  - `pages/ChapterAdminHandler.php` (the `sendEditorApproved` call in `chapterAdminSend`).

**Interfaces:**
- Consumes: `Correspondents::addresses`, `forBook` (Task 1).
- Produces:
  - `Mailer::sendEditorApproved(Mailable $mailable, array $recipients, string $event, ?int $submissionId = null, ?int $chapterId = null, ?string $subject = null, ?string $bodyHtml = null, bool $withCc = false): int`;
  - `sendAutomaticReminder` keeps its signature and never sends Cc.

- [ ] **Step 1: Change `Mailer::dispatch`.** Add a `bool $withCc` parameter. When `$submissionId` is set, compute `Correspondents::addresses((new Correspondents())->forBook($submissionId, $this->contextId), $sender ? [email, name] : null, [$recipient email], $withCc)` per recipient. Then:
  - `$mailable->cc(...)`, called with nothing when the list is empty;
  - `$mailable->replyTo(...)`, only when replyTo isn't empty.

  The mailable is reused across recipients, so reset Cc/Reply-To per recipient: set the `cc` and `replyTo` properties to `[]` first.
- [ ] **Step 2: Fix the no-sender path.** Replace `$mailable->from(...)` (it throws for `Sender` mailables) with `$mailable->setAddress($contactEmail, $contactName, 'from')`. PKP's `Mailable::setAddress` is public; check that before using it. If it isn't, ledger a ruling with the alternative.
- [ ] **Step 3: Pass `withCc: true`** in `ChapterAdminHandler::chapterAdminSend`. `ProposalHandler` and `AnnouncementSender` stay unchanged.
- [ ] **Step 4: Verify in the container** `omp-cm-co`. Use fixture book 4, sender `fxvoled`, and set the list to fxvoled plus a manager with a CLI script calling `VolumeSettingsRepository::saveMany(4, ['correspondents' => '<ids>'])` from a CLI script. Then:
  - a message from the chapter page to chapter 3: the mail log shows `Cc:` the manager only, and `Reply-To:` fxvoled plus the manager;
  - a board invitation (bulk) shows `Reply-To:` but no `Cc:`;
  - the suite is OK.
- [ ] **Step 5: Commit** "Plugin emails: Cc the correspondence list on individual sends, Reply-To on all".

### Task 3: OMP's emails to chapter authors

**Files:** Modify `classes/ChapterEmailPolicy.php`.

**Interfaces:**
- Consumes: `Correspondents::addresses`, `senderQualifies`, `forBook`, `candidateIds` (Task 1).

- [ ] **Step 1: Widen `authorEmails`** to the chapter's contributors too. Get the chapter row through `link->chapter_id`, then its authors' emails via `ChapterUserRepository::getForChapter` plus `Repo::author()->get`, lower-cased and unique.
- [ ] **Step 2: When To holds a chapter author:**
  - always clear Cc and Bcc first;
  - if `senderQualifies($request user id, candidateIds(book, context))`, set Cc and Reply-To on the Symfony message from `addresses(forBook(book), sender, To, true)`. Use `Address` objects with names. Only call `replyTo()` when the list is non-empty.
- [ ] **Step 3: Verify in the container:**
  - an editor decision on a fixture chapter submission (book 4), recorded via the workflow UI or the API, with an author in To → the mail log shows the list Cc (minus the sender) and Reply-To;
  - a discussion message posted by the chapter author `fxch03` → no Cc;
  - a review request to a reviewer → no Cc, no Reply-To change.
- [ ] **Step 4: Run the suite and commit** "OMP's emails to chapter authors: the correspondence list in Cc and Reply-To".

### Task 4: Sender signature

**Files:**
- Modify:
  - `locale/en/emails.po`, `locale/de/emails.po` (the three bodies);
  - `pages/ChapterAdminHandler.php` (`composition`);
  - `OcmSchemaMigration.php` (`SCHEMA_VERSION = 5`);
  - `OmpCollectionManagerPlugin.php` (`if ($installed < 5)` reinstalls the three templates with `false`).

- [ ] **Step 1: Change the closing lines** of the three bodies to the Global Constraints text.
- [ ] **Step 2: In `composition()`,** call `$mailable->sender($request->getUser())` before `setData`.
- [ ] **Step 3: Add the schema 5 block,** after the `< 4` block.
- [ ] **Step 4: Verify in the container.** After the upgrade, `schemaVersion` is 5 and the default bodies contain `{$signature}`.
  - The chapter-page text box ends with `<p>Kind regards,</p><p>Valeria Volume-Editor</p>`. If the editor has a profile signature, it shows that instead.
  - A board invitation in the mail log is signed by the clicking editor.
- [ ] **Step 5: Run the suite and commit** "Sign the plugin's emails with the sender".

### Task 5: Settings section, "Message the editors", guide

**Files:**
- Modify:
  - `pages/VolumeSettingsHandler.php` (`SECTIONS` gets `'correspondence'` after `'book'`; a `saveCorrespondence` path; page vars);
  - `templates/volumeSettings.tpl`;
  - `classes/volume/VolumePage.php` (`messageUrl`);
  - `locale/en/locale.po`, `locale/de/locale.po`;
  - `docs/volume-editors.md`.

**Interfaces:**
- Consumes: `candidates`, `forBook`, `Correspondents::NONE` (Task 1).

- [ ] **Step 1: The settings section.** "Correspondence" holds:
  - the explanation text: "These people get a copy of every email to a chapter author, and the authors' replies go to all of them. Emails to all authors at once (invitations from the board, announcements) only send the replies to them.";
  - one checkbox per candidate (`correspondents[]` = user ID; name, email, role label);
  - Save.

  Saving does the following:
  - keeps only the posted IDs that are in `candidateIds`;
  - stores them comma-joined, or `none` when none are ticked;
  - shows the note "Nobody gets copies; replies go to the sender." when the stored value is `none`.
- [ ] **Step 2: `VolumePage`.** For chapters without a workflow URL, `messageUrl` is `mailto:` plus the list's addresses comma-joined (URL-encode each address), and falls back to `mailto($contact)` when the list is empty. Change the help text of "Contact for questions": "Shown on the volume page. "Message the editors" writes to the people under Correspondence; this address is used only if nobody is listed there."
- [ ] **Step 3: Locale keys** in en and de: section title, explanation, role labels `volumeEditor` / `manager`, empty note, help text.
- [ ] **Step 4: The guide `docs/volume-editors.md`:**
  - add the section "Who sees the correspondence" (what the list does, the default of all volume editors, individual vs bulk, the signature);
  - reword rule 3 in "Emails": an email to a chapter author carries in Cc only the book's correspondence list, never Bcc;
  - list the section in Contents.
- [ ] **Step 5: Verify in the container:**
  - the section lists fxvoled (volume editor) and the managers, with the defaults ticked;
  - saving with none ticked stores `none`, and a chapter-page message then has no Cc and no plugin Reply-To;
  - a posted foreign user ID is ignored;
  - a chapter author (`fxch03`) can't open the section;
  - the volume page's "Message the editors" is a `mailto:` with the list.
- [ ] **Step 6: Run the suite and commit** "Correspondence section on the book's settings page".

### Task 6: Check with production's mail settings

**Files:**
- Modify: `dev/build-install.sh` (set the three settings in the dev `config.inc.php`: `force_default_envelope_sender = On`, `default_envelope_sender = omp@localhost`, `force_dmarc_compliant_from = On`).
- Possibly: `classes/Mailer.php` / `classes/ChapterEmailPolicy.php`.

- [ ] **Step 1: Set the three lines** in the running `omp-cm-co` `config.inc.php` too, the same way.
- [ ] **Step 2: Repeat the Task 2 and Task 3 sends.** Expected in the mail log:
  - `From: "Valeria Volume-Editor via …" <omp@localhost>`;
  - `Reply-To` = the list plus the sender only;
  - no `omp@localhost` in Reply-To.
- [ ] **Step 3: If `omp@localhost` (or the press contact) appears in Reply-To,** that is a finding. Remove `default_envelope_sender` from Reply-To at the last point before sending. Use the earliest hook that runs after PKP's rewrite, verified in the container. Record it as a `Ruling:` with the hook used. Show the failure in the mail log before the fix and its absence after.
- [ ] **Step 4: Run the suite and commit** "Dev container mirrors production's mail sender settings" (plus the fix if any).
