# Chapter page for volume editors — design

Status: draft for approval, 2026-12-03. Branch `chapter-page` (worktree
`.claude/worktrees/chapter-page`), based on `main`.

## Intent

The volume editor of book 1 on production has to restart the volume in the
plugin's workflow. The 14 chapter authors have only received one misleading
message: core OMP said the volume was accepted, from a test run before the
plugin existed. Nobody has been sent an invitation through the plugin yet. The
volume editor wants to write to each author **individually**: explain the
earlier message and invite them to their chapter. They also want to send an
invitation **again** later, for example when it ended up in spam.

Today a board card only links somewhere once its chapter has been uploaded,
and invitations go out only in bulk, once per author. Before an upload, the
volume editor has no place to manage a single chapter.

## Goals

- Every card on the chapters board opens a chapter page, uploaded or not.
- On that page, the volume editor writes and sends one invitation to one
  author. The text starts from the press template, filled in, and is fully
  editable. They can send it again at any time.
- A shared note, written once per volume, starts every invitation's text.
  The editor adjusts it per author (decision **B**).
- The page shows what happened so far: emails sent, link opened, account
  created, reminders.
- The editor can move through the chapters one by one (previous/next, and
  "open the next chapter after sending").

## Non-goals

- Changing the bulk "Send N invitations" button on the board. It stays as it
  is (see Calls).
- Editing chapter titles or contributors. They stay in the book's
  Publication → Chapters.
- Setting the volume deadline. The volume page (branch `worktree-volume-page`)
  does that.
- Any change to production data as part of this work.

## Anti-goals

- An email goes out that the editor did not see and approve. Every send is one
  explicit click for one author, through `Mailer::sendEditorApproved`.
- An author receives an invitation without a deadline, or with a broken or
  someone else's link.
- Opening the page marks the invitation as "opened". The one-click link is
  only shown and copied, never followed by the page.

## Constraints

- Access: volume editors of the book (`VolumeEditors::isVolumeEditor`) and
  press managers or site admins, the same as the board.
- Every email goes through `Mailer`. It logs every send in `ocm_email_log`
  and honours "emails suppressed".
- No schema change. The other branch takes schema version 3.
- Coordination with session `omp-collection-manager-f5` (volume page):
  - it owns the `ChapterInvitation` constructor and `ProposalHandler::send()`;
  - this branch owns `Mailer`;
  - both touch `volume.tpl` and `VolumeHandler::card()`; whoever merges second
    rebases.
  - The "follows the volume deadline" rule is theirs,
    `DeadlineFollow::follows()`; this branch uses it and doesn't copy it.

## Approaches

1. **New plugin page `ompCollectionManager/chapterAdmin/<chapterId>`**
   (chosen). Server-rendered Smarty page in the dashboard layout, like the
   board. Plain POST forms, like `send` and `rollUp`. Fits everything the
   plugin already does and needs no build step.
2. A modal on the board (Vue or a jQuery modal). Faster to reach, but there's
   no room for history plus composer, it can't be linked to, and the plugin
   has no JS build.
3. Core OMP's workflow "Discussions/Email" for the book. That would put the
   email in the book's discussion log, but it doesn't know chapters, links or
   deadlines, and authors have no stage assignment on the book.

## Design

### Access and URLs

- `GET  ompCollectionManager/chapterAdmin/<chapterId>`: the page. 404 or the
  "no access" message if the chapter doesn't belong to a book the user may
  manage.
- `POST ompCollectionManager/chapterAdmin/<chapterId>/send`: send one
  invitation (CSRF).
- `POST ompCollectionManager/chapterAdmin/<chapterId>/deadline`: set or clear
  this chapter's own deadline (CSRF).
- `POST ompCollectionManager/invitationNote`: save the volume's shared note
  (CSRF), from the board.
- Board: `VolumeHandler::card()` gets `adminUrl`. The card title links there.
  The existing link to the chapter's workflow moves onto the chapter page as
  "Open chapter workflow", shown once a chapter submission exists.

### Page content

Header: breadcrumb (Proposals · book title · Chapters board), "N. Chapter
title", status pill (the board's label and tone), previous/next chapter
buttons (by chapter number).

Left column:
- **Authors**: one block per `ocm_chapter_users` row. Name, email, account
  status ("no account yet" or "account since <date_registered>").
- **Deadline**: the chapter's effective deadline (its own, else the volume
  default). Says "follows the volume deadline" or "own deadline" per
  `DeadlineFollow::follows()`. A "Set a different deadline for this chapter"
  date field. Clearing it returns to the volume deadline. A red notice when
  there is no deadline at all.
- **One-click link** per author (only if no account yet, as on the board),
  with a copy button and the hint not to open it.
- **History**, newest first, merged from:
  - `ocm_email_log` for the chapter: invitation, reminder, declined,
    cancelled, with sender and "suppressed" marked;
  - `ocm_chapter_users`: `date_invited`, `date_first_opened`,
    `date_registered`;
  - `ocm_chapter_state`: `declined_at`, `cancelled_at`.

Right column, **invitation composer**:
- To: the author, a select if the chapter has several. Each author gets their
  own email with their own link.
- Subject: the template subject, rendered.
- Text: the template body rendered with this author's name, chapter title,
  formatted deadline, link and press name. The volume's shared note (if any)
  is inserted as a paragraph after the salutation. Editable plain textarea.
- Button "Send invitation", or "Send again" once an invitation for this
  author is in the log. Checkbox "then open the next chapter".
- Sending is disabled, with the reason, when there is no deadline, the
  chapter is closed (declined/withdrawn), or the author has no email.
- After sending: a notice "Invitation sent to …" (or "logged only: emails are
  suppressed"), and either the same page or the next chapter.

### Sending

- `Mailer::sendEditorApproved()` gets an optional `?string $subject = null,
  ?string $body = null`. When given, they replace the template's subject and
  body. Otherwise behaviour is unchanged, so the other branch's announcement
  email is unaffected.
- The textarea text is turned into HTML: escape, paragraphs on blank lines,
  `<br>` on single newlines, URLs made links. It is sent as is, with no
  further variable substitution.
- The send is logged as `EVENT_INVITATION`, so the bulk button counts this
  author as invited and won't send a second, generic invitation.
- `ocm_chapter_users.date_invited` is set when the chapter link is created
  (also at adoption), not when an email goes out. It is left alone and shown
  in the history as "chapter link created". "Invitation sent" comes only from
  the email log. The chapter state is not changed.

### Shared note (decision B)

- Stored as a plugin setting of the press: `invitationNote.<proposalId>`
  (text). No schema change.
- Edited on the chapters board in a small "Note for invitations" box, folded
  by default, with its own save button.
- Only pre-fills the composer. Changing it later doesn't change emails already
  sent.

### Localization

New keys in `locale/en` and `locale/de` (`chapterAdmin.*`, `board.note.*`).
The invitation template itself is unchanged, because the other branch edits it.

### Tests

- Unit: the text-to-HTML conversion; inserting the note after the salutation;
  the history list; the effective deadline. `Mailer` needs OMP and a
  database, so the override is checked in the dev container: the edited text
  arrives, and the send is logged.
- Fixture: the existing dev fixture already has chapters in every state; check
  the page for an uninvited, an opened, a registered and an uploaded chapter
  in the dev container, and that every card links.

### Documentation

`docs/volume-editors.md`: the board section says the titles open the chapter
page. A new short section "Writing to an author" covers the composer, the
shared note and "send again".

## Calls made by Claude (please check)

- The bulk "Send N invitations" button stays. For book 1 it would send 14
  generic invitations without your note, so don't use it there. Each
  individual send is logged, so the count drops as you go.
- The shared note is stored per volume, not per press.
- Plain textarea, not a rich-text editor. Simpler and predictable; links in
  the text become clickable.
- A chapter with several authors: one email per author, chosen in "To".
- Sending again is never blocked or rate-limited. The history shows earlier
  sends right above the button.

## Left to the builder

- Exact HTML-to-text rendering of the stored template body for the textarea.
- Styling, within `css/editor.css` and the board's look.
- Whether the composer remembers an unsent draft. Not required.
