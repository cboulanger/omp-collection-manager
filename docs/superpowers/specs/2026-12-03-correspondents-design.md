# Correspondence list and sender signature — design

Status: for approval, 2026-12-03. Branch `correspondents` (worktree
`.claude/worktrees/correspondents`), based on `main` at af35ebf (PR #12
merged).

## Intent

A book's editors share the correspondence with its chapter authors. Today
an email to an author goes from one editor to the author alone. Answers
reach only that editor, and the others don't see what was written. The
plugin's emails also end with the press name ("Kind regards, Test Press").
They should end with the person who actually writes.

## Goals

- **A correspondence list per book.**
  - The editors choose who always sees the conversation with the authors.
    The candidates are the book's volume editors and the press managers.
  - The list is shown in its own section of the book's settings page.
- **Copies and replies.** When someone writes to a chapter author:
  - everyone on the list except the sender is in **Cc**, visibly;
  - everyone on the list, and the sender, is in **Reply-To**.
- **Coverage.** This applies to:
  - the plugin's own emails to authors: chapter invitations, messages from
    the chapter page, volume announcements, and later the deadline
    reminders;
  - OMP's own emails to a chapter author from a chapter submission's
    workflow: decisions, revision requests, discussion messages.
- **Only individual emails get the Cc** (decided by the user). Individual
  emails are those sent from the chapter page and OMP's own emails to an
  author. Bulk sends get the Reply-To but no Cc: invitations from the board,
  volume announcements, and reminders.
- **Signature.** The plugin's templates end with the sender: their OMP
  profile signature, or their full name if they have none. The text box on
  the chapter page shows it already filled in for the logged-in editor.
- **"Message the editors"** on the volume page writes to the list's
  addresses for chapters not yet submitted. Today it uses an address found
  in the "Contact for questions" field.

## Non-goals

- Addresses without an OMP account (a shared mailbox). They can be added
  later as one optional field if needed.
- Emails to reviewers, and OMP emails that don't go to a chapter author.
  They stay as OMP sends them.
- Receiving or threading replies in OMP. Replies land in the mailboxes;
  pasting them into the record stays manual (#12).
- Sending the reminders. Nothing calls the reminder function yet. This
  design only makes sure they get the Reply-To when they come.

## Anti-goals

- An author sees another author's address. Cc and Reply-To only ever hold
  list members and the sender.
- An email goes to someone who has lost their role on the book: a volume
  editor removed from the book, or a press manager who no longer is one.
- Someone gets a copy of their own email.
- The list changes what counts as "invited" or "already sent". The email
  log stays as it is: one row per author.

## Constraints

- **Earlier rule R3, changed by the user.** "An email to a chapter author
  never carries Cc or Bcc." It becomes: an email to a chapter author carries
  in Cc only the book's list, and no Bcc. Any other Cc or Bcc is still
  removed in `ChapterEmailPolicy`.
- **Sending** goes through `classes/Mailer.php` (plugin emails) and
  `classes/ChapterEmailPolicy.php` (OMP emails about a chapter submission,
  via the `MessageSendingFromContext` event).
- **DMARC.** With `force_dmarc_compliant_from`, PKP's Mailer rewrites From
  to the press address and adds the original From to Reply-To if it is
  missing (`lib/pkp/classes/mail/Mailer.php`, `promoteFromToReplyTo`). It
  may run this a second time in `sendSymfonyMessage`, after our listener has
  set Reply-To. From is then already the press address, so the press address
  could be added to Reply-To.
  - Production has `force_dmarc_compliant_from = On` (confirmed by the
    user).
  - The dev-container checks therefore run with the setting on, and also
    off.
  - If the press address shows up in Reply-To when it is on, remove it again
    at the last point before sending (the `Mail::send::before` hook or
    equivalent). The test that shows it comes first.
- **Settings storage.** Book settings live in `ocm_volume_settings` through
  `VolumeSettingsRepository`. An empty value means no row.
- **Access.** The settings page keeps its current access check: the book's
  volume editors and the press managers.

## Approaches

**A. One shared rule, applied in two places** (chosen by the user).
- `Correspondents` works out the Cc and Reply-To for a book and a sender.
- The plugin's `Mailer` applies it to its own emails.
- `ChapterEmailPolicy` applies it to OMP's emails to chapter authors.
- The rule is unit-tested once.

**B. Everything in the email event listener.** Rejected. The listener
would have to recognise the plugin's emails by their book. It would then
also see OMP's emails about the book submission itself (to the volume
editors about the proposal), and telling which are "to an author" gets
fragile.

## Design

### The list

- Stored as the book setting `correspondents`, a comma-separated list of
  user IDs. It is added to `VolumeSettingsRepository::KEYS`.
- **Not set** (no row): the list is the book's volume editors,
  `VolumeEditors::forBook()`. A volume editor added later is included
  automatically.
- **Set to nobody**: the value is `none`. There is no Cc, and the OMP
  default Reply-To applies.
- **At send time**, an ID is kept only if:
  - the user still exists and isn't disabled;
  - the user is still a volume editor of the book or a press manager of
    the press.

  Nobody needs to edit the list when roles change.

### `classes/Correspondents.php`

- `forBook(int $bookId): User[]` returns the effective list, as above.
- A pure function carries the rule, with unit tests:

  ```
  Correspondents::addresses(array $list, ?string $senderEmail, array $toEmails, bool $withCc): array{cc: string[], replyTo: string[]}
  ```

  - `cc` is the list's addresses, minus the sender and minus anyone
    already in To. It is empty when `$withCc` is false.
  - `replyTo` is the list's addresses plus the sender, without duplicates.
    It is empty when the list is empty, so the OMP default applies.
  - Addresses are compared lower-cased. Names are kept for display.
- `candidates(int $bookId, int $contextId): array` returns the book's
  volume editors and the press managers, for the settings page. Each entry
  says whether the person is on the list now.

### Plugin emails (`Mailer`)

- `dispatch()` already receives the book (`$submissionId` is the book's
  submission ID in all three callers) and the sender (`sentBy`). Before
  `Mail::send`, it adds:
  - **Cc**, only when the caller asks for it;
  - **Reply-To** for all sends, including `sendAutomaticReminder`.
- `sendEditorApproved()` gets a `bool $withCc = false` parameter.
  - `ChapterAdminHandler::chapterAdminSend` passes `true`.
  - The board's bulk invitations (`ProposalHandler`) and
    `AnnouncementSender` keep the default, `false`.
- **Existing bug in reminders.** For a send without a sender
  (`sendAutomaticReminder`), `Mailer` calls `$mailable->from(...)`. The
  plugin's mailables use PKP's `Sender` trait, which throws on `from()`.
  Fix: set the press address with `setAddress(..., 'from')` or a neutral
  mailable path, and cover it with a test if possible without a database.
- **The email log is unchanged.** It still has one row per author, so Cc
  recipients are not logged as recipients.

### OMP emails (`ChapterEmailPolicy`)

- The listener already finds the chapter submission's link
  (`link->book_submission_id`) and checks whether To holds a chapter
  author.
- **Chapter authors** are the authors assigned to the chapter submission
  *and* the chapter's contributors with an email address. This means
  co-authors without an account count, including core's
  `DecisionNotifyOtherAuthors` emails when the press notifies all authors.
- **The rule applies only when the sender is on the candidate set**: a
  volume editor of the book or a press manager. Otherwise the message keeps
  today's behaviour, and all Cc and Bcc are removed. That covers:
  - an author writing to a co-author in a discussion;
  - emails without a logged-in user (jobs, the command line).

  A volume editor who is also a chapter's author counts as an editor.
- When the sender qualifies and To holds a chapter author:
  - remove all Cc and Bcc, as today;
  - then set Cc to the book's list, minus the sender (the logged-in user)
    and minus the To addresses;
  - set Reply-To to the list plus the sender.
- When To holds no chapter author (reviewers, editors' notifications),
  nothing changes.

### Signature

- The three templates (invitation, message, announcement) in en and de end
  with `<p>Kind regards,</p>{$signature}`. In de: `<p>Mit freundlichen
  Grüßen</p>{$signature}`.
  - `{$signature}` is PKP's sender variable: the profile signature
    (sanitized) or `<p>Full Name</p>`.
  - It is filled in when `$mailable->sender($user)` has been called.
- **The chapter page's text box.** `ChapterAdminHandler::composition()`
  calls `sender($user)` on the mailable before reading `viewData`, so the
  box shows the logged-in editor's signature.
- **Sends without a sender** (reminders) keep a press signature. A
  reminder template, when it exists, ends with `{$contextName}`.
- **Schema 5.** The upgrade reinstalls the default text of the three
  templates. A press's own edited templates are kept, as in schema 4.
- **The board's bulk invitations** use the template with the editor who
  clicks as sender, so they are signed by that editor.

### Settings page

- A new section, **"Correspondence"**, in the book's settings tabs, after
  "Book". It holds:
  - a short explanation: "These people get a copy of every email to a
    chapter author, and the authors' replies go to all of them";
  - one checkbox per candidate: name, email address, and role (volume
    editor / press manager);
  - a Save button.
- Saving all candidates unticked stores `none`. The page then shows a note:
  "Nobody gets copies; replies go to the sender."
- POST with CSRF, as the other sections. IDs that are not candidates are
  ignored.
- **"Contact for questions"** stays in the guidelines as text shown on the
  volume page. It no longer drives the "Message the editors" link. Its help
  text says so.

### "Message the editors"

- For chapters without a submission, `VolumePage` builds
  `mailto:a@x,b@y` from the list's addresses, instead of the address found
  in "Contact for questions".
- When the list is empty (`none`), it falls back to that address, as
  today.

### Localization, docs, tests

- New keys in en and de: the settings section, its explanation, the role
  labels, the empty-list note, and the new help text for "Contact for
  questions".
- **The guide `docs/volume-editors.md`:**
  - a new section, "Who sees the correspondence";
  - "Emails": rule 3 reworded;
  - the signature.
- **Unit tests** (no database):
  - `Correspondents::addresses`: the sender is excluded from Cc, people
    already in To are excluded from Cc, the sender is in Reply-To, the list
    is empty, there are duplicates or mixed-case addresses, and the
    no-Cc mode for reminders;
  - parsing the stored setting: not set, `none`, IDs.
- **In the dev container:**
  - a message from the chapter page has Cc = the other list members and
    Reply-To = list plus sender (mail log);
  - a board invitation and an announcement have Reply-To but no Cc;
  - an OMP decision email to a chapter author gets the same, and a
    reviewer email doesn't;
  - an email from a press manager who isn't on the list puts them in
    Reply-To, and the list in Cc;
  - with the list set to nobody, there is no Cc and the default Reply-To
    applies;
  - the signature shows the logged-in editor in the text box and in the
    sent email;
  - the upgrade from schema 4 to 5.

## Calls made by Claude (please check)

- **The sender is always in Reply-To**, even when not on the list, so
  replies to a press manager's email also reach that manager.
- **Not set means all volume editors**, and it follows the book's volume
  editors as they change. Once you save the section, the list is exactly
  what you ticked.
- **People lose their place on the list automatically** when they lose
  their role on the book.
- **"Contact for questions" stays** as text on the volume page. Only the
  "Message the editors" link moves to the list.
- **Reminders are signed by the press**, because nobody sends them.
- **Discussion notifications**: OMP already emails each participant of a
  discussion. The Cc doesn't add someone who is already in To, but a
  volume editor who is a participant can still get both the notification
  and the Cc copy of the email to the author.
