# Chapter record and author messages — design

Status: draft for approval, 2026-12-03. Branch `chapter-record` (worktree
`.claude/worktrees/chapter-record`), based on `main` at 6bd4366 (PRs #9
and #10 merged).

## Intent

The volume editor needs to reconstruct, later, everything that passed
between them and a chapter's author. OMP only sees the emails it sends
itself, and today it keeps only *that* they went out, not their text. The
authors' answers arrive in the editor's own mailbox and are lost to OMP.

Today the chapter page also offers the invitation email for chapters whose
author has long since answered it. Once an author has answered, the editor
needs a general way to write to them.

## Goals

- **A record per chapter**: a list of entries, each with:
  - a free title ("Email by author Feb 2nd", "My reply March 25th"),
  - a date,
  - an HTML body,
  - who added it and when.

  The record is kept for good, so the chapter's history can be
  reconstructed.
- **Add to record**: the editor pastes any email or note, from the author or
  their own, sent outside OMP. Pasted formatting is kept.
- **Emails sent from the chapter page are recorded automatically** with their
  exact subject and text. This covers invitations and messages.
- **Message box**: once the author has answered the invitation, the page
  offers a general message to the author instead of the invitation.
- The record is shown in the chapter's history, merged with what is already
  there (link opened, account created, reminders …). Entries with a body can
  be expanded.

## Non-goals

- Receiving email in OMP, or forwarding replies automatically.
- Showing the record to authors. It is for the book's volume editors and
  press managers only, like the chapter page.
- Recording reminders and the board's bulk invitations with their text. They
  are not written by the editor, and their template text can be looked up.
  They stay in the history as today, from the email log.
- Editing or deleting entries (see Calls).
- Importing the emails sent before this exists. Paste them with "Add to
  record".

## Anti-goals

- An entry is silently lost or changed after it was saved.
- Pasted HTML runs script, or loads anything, in an editor's or manager's
  browser beyond what OMP already allows.
- The record changes what counts as "already invited". The email log stays
  the only source for that, for the bulk button and "Send again".

## Constraints

- **Access**: the same as the chapter page. `ChapterAdminHandler::chapterContext()`
  checks volume editors of the book and press managers.
- **Sending**: through `Mailer::sendEditorApproved()` with the subject/body
  override from #10. One author per click. The email log is unchanged.
- **Schema**: version 3 → 4, adding one table through `OcmSchemaMigration`'s
  existing upgrade path. A new email template is installed in
  `upgradeSchema()` before `up()`, as for version 3.
- **HTML**: stored and shown only after
  `PKP\core\PKPString::stripUnsafeHtml()`. That uses OMP's `allowed_html`:
  links, emphasis, lists, `p`, `br`, `img` and a few more. Everything else is
  reduced to its text.

## Approaches

**A. A new record table, separate from the email log** (chosen by the user).
Each entry is a row with title, date, HTML body, author and source. Emails
sent from the page write the email log, as today, *and* a record entry.
"Already invited" logic doesn't change.

**B. Extend the email log with text columns and add manual entries there.**
Rejected. The log decides "already invited" (`wasSent`), so every reader
would have to exclude hand-made entries. That is fragile.

**C. OMP's discussions on the chapter submission.** Rejected. That
submission only exists after the first upload, so the invitation phase
couldn't be recorded.

## Design

### Data (schema version 4)

Table `ocm_chapter_records`:

| column | type | |
| --- | --- | --- |
| `record_id` | bigint, auto | |
| `chapter_id` | bigint, index | `submission_chapters.chapter_id` |
| `chapter_user_id` | bigint, nullable | the author the entry concerns, if any |
| `log_id` | bigint, nullable | the `ocm_email_log` row of an email sent from the page |
| `delivery` | string(16), nullable | for sent emails: `sent` or `suppressed` (emails switched off) |
| `source` | string(16) | `invitation`, `message` (sent from the page), `manual` |
| `title` | string(255) | |
| `date_event` | datetime | when it happened; sorts the history |
| `body` | mediumtext | sanitized HTML |
| `created_by` | bigint | user ID |
| `date_created` | datetime | |

`classes/ChapterRecordRepository.php`:
- `add(int $chapterId, ?int $chapterUserId, string $source, string $title, string $dateEvent, string $bodyHtml, int $createdBy): int`
  sanitizes the body before inserting it;
- `getForChapter(int $chapterId): array` returns plain objects ordered by
  `date_event`, then `record_id`.

There is no update or delete method.

### Which email box the page shows

Per author, judged by that author's own data. A co-author who never answered
keeps the invitation even when the other author has registered.
- **Invitation**: this author has no account (`date_registered` empty), the
  chapter has no chapter submission, and the chapter isn't closed. In other
  words, this author hasn't answered yet. Opening the link alone doesn't
  count as an answer.
- **Message**: every other case, including closed chapters. A message to an
  author who declined can still be needed.
- A pure function, `EmailKind::for(bool $registered, bool $hasSubmission, bool $closed): string`
  (`invitation`|`message`), carries the rule and has unit tests.
- Blocked only when the author has no email address. A message needs no
  deadline.

A small link under the box switches to the other kind for this author:
"Write a message instead" or "Send the invitation instead". There are cases
in between, like an author who answered by email but never opened the link.

### HTML composer and short links

- **Short links in the templates.** The invitation template shows link text
  instead of the long addresses, in en and de:
  - `<a href="{$chapterInvitationUrl}">Open your chapter page</a>`;
  - `<a href="{$volumePageUrl}">Read the volume page</a>`.

  The message template does the same. The schema-4 upgrade reinstalls the
  default invitation text (`installEmailTemplates(..., 'OCM_CHAPTER_INVITATION', false)`).
  A press's own edited version stays as it is. The board's bulk invitations
  use the template, so they get the short links too.
- **Formatted text box.** The composer's text becomes an editable box
  (`contenteditable`), the same kind as "Add to record":
  - it shows the filled-in template HTML as the author will see it, with the
    links as clickable text;
  - on submit, its HTML goes into a hidden field;
  - the subject stays a one-line field.
- **Inserting the note.** The volume's shared note (invitations only) is
  inserted as its own paragraph after the first paragraph, the salutation.
  The note's own text is escaped and its lines become `<br>`.
- **Sanitizing.** The HTML is cleaned server-side with `stripUnsafeHtml`
  before it is sent and recorded. Empty after cleaning → error `empty`.
- **Missing-link warning.** If an invitation's HTML no longer contains this
  author's one-click link (the `href` with their link key), the page refuses
  to send. Error `linkMissing`: "the link to the author's chapter page is
  missing".
- **Existing helpers.** `InvitationText::fill` stays. `toPlainText` and
  `toHtml` are no longer used by the composer; remove them if nothing else
  uses them. A new `InvitationText::insertNoteHtml(string $html, string $note): string`
  is unit-tested.

### Message email

- New mailable `mailables/ChapterMessage.php`, template key
  `OCM_CHAPTER_MESSAGE`.
- Variables: `authorName`, `chapterTitle`, `chapterUrl` (the author's
  one-click link), plus the context variables. All go through `MailText`, like
  the invitation.
- Default text (en and de in `locale/*/emails.po`, HTML like the invitation):
  - subject: `About your chapter "{$chapterTitle}"`;
  - body: salutation `Dear {$authorName},`, an empty paragraph, your chapter
    page `{$chapterUrl}`, then the signature.
- The press can edit the template in OMP's email templates, like the others.
- The composer is the same as the invitation's (subject plus plain text,
  `InvitationText`). The volume's shared invitation note isn't inserted.
- Sending logs `EmailLogRepository::EVENT_MESSAGE = 'chapter_message'` and
  adds a record entry with `source = message`:
  - title: `Message sent: "<subject>"`;
  - body: the HTML the editor approved (the mailable body, without anything
    OMP adds around it when it renders the email).
- An invitation sent from the page adds a record entry with
  `source = invitation`, titled `Invitation sent: "<subject>"`.
- **When the entry is written.** After `Mailer` has dispatched:
  - `Mailer` exposes the ID of the log row it wrote for the recipient
    (`lastLogId(): ?int`), and the entry stores it as `log_id`.
  - `delivery` is `suppressed` when emails are switched off for the press
    (the history marks it "not sent: emails switched off"), otherwise `sent`.
  - If `Mail::send` throws, no record entry is written, and the error
    surfaces as today. The log row that `Mailer` wrote before sending stays;
    that's existing behaviour.

### Add to record

- On the chapter page, an "Add to record" button above the history opens a
  form:
  - **Title**: required, at most 255 characters.
  - **Date**: date and time, defaulting to now. Kept apart from the title
    because the history is sorted by it.
  - **Author**: a select, only if the chapter has several authors. Optional.
  - **Text**: an editable box (`contenteditable`) that keeps pasted
    formatting. On submit, its HTML goes into a hidden field. Plain text
    pasted from a mail program arrives as paragraphs.
- POST op `chapterAdminRecord` (CSRF), then a redirect back to the page with
  `saved=record`.
- The text is sanitized server-side with `stripUnsafeHtml`. Empty after
  sanitizing → error `recordEmpty`, nothing saved.

### History

- `ChapterHistory::build()` gains a fifth argument, `array $records`. Each
  record becomes an entry with:
  - `event = 'record'`, `date = date_event`;
  - `title`, the sanitized `body`;
  - `who` = the author's name if `chapter_user_id` is set;
  - `sentBy = created_by`.
- An email-log row and the record entry that points to it (`log_id`)
  describe the same event. The history shows the record entry, which has the
  text, and hides that log row. Older invitations without a record keep
  their log line.
- Entries with a body are collapsed and open on click (`<details>`). The body
  is printed as stored. It is already sanitized, so it isn't escaped a
  second time. Every other value is escaped as today.

### Localization, docs, tests

- New keys in en and de: `chapterAdmin.message.*`, `chapterAdmin.record.*`,
  `history.message`, `history.record`, the email template.
- The guide `docs/volume-editors.md`, section "Writing to an author", gets the
  message box, "Add to record", and that entries can't be changed afterwards.
- Unit tests (no DB):
  - the box rule (a pure function);
  - `ChapterHistory` with records, including the duplicate rule;
  - conversion for the message text (reuses `InvitationText`).
- In the dev container:
  - schema upgrade 3 → 4 on the existing fixture;
  - a message to a registered author arrives and appears in the record;
  - pasted HTML with `<script>`, `<img onerror>` and a `<table>` comes out
    sanitized;
  - access refused for a chapter author;
  - an invitation sent from the page shows one history line, with its text.

## Calls made by Claude (please check)

- **Entries can't be edited or deleted.** It's an audit trail. A mistake is
  corrected by adding another entry. A press manager could delete a row in
  the database if really needed.
- **Pasted HTML is reduced to what OMP allows** in its own rich text
  (`allowed_html`). Quoted email threads lose their indentation but keep
  their text. Images in a pasted email stay as links to remote images, which
  your browser loads when you open the entry.
- **Reminders and bulk invitations aren't recorded with text.** They stay as
  one line each, from the email log.
- **The date of a manual entry defaults to now**, separately from the title.
  For "Email by author Feb 2nd", set the date to Feb 2nd so the history
  sorts correctly.
- **"Answered the invitation" is judged per author**: this author has an
  account, or the chapter has a submission, or it's closed. Opening the link
  doesn't count. A co-author who never answered keeps the invitation. The
  switch link covers the cases in between.
- **The record stores the body you approved**, not the fully rendered email
  with anything OMP adds around it.
- **Emails switched off:** the entry is still written and marked "not sent".
  If sending fails with an error, no entry is written.
- **The message links to the author's one-click link.** A registered author
  who isn't logged in is asked to log in; a declined author sees that the
  chapter is closed.
- **Link text:** "Open your chapter page" and "Read the volume page" (de:
  "Ihre Kapitelseite öffnen", "Die Bandseite lesen").
- **An invitation can't be sent without the author's own link** (it was
  deleted in the text box). Messages have no such check.

## Left to the builder

- Exact markup and styling of the record form and the expandable entries,
  within `css/editor.css`.
- The `contenteditable` paste details, as long as the result is sanitized
  server-side.
