# Volume page and volume settings — design

Date: 2026-12-03
Status: draft for approval
Mockup: `.superpowers/brainstorm/29876-1796286572/content/volume-page.html` (not committed)

## Intent

Chapter authors today only see their own chapter page (`templates/chapter.tpl`).
Everything else they need to write the chapter — citation style, length, the
volume's timeline, templates, who the editors are — reaches them by email, if
at all, and goes stale. The volume editors have no place in the plugin to keep
this information.

The **volume page** is a one-stop page per edited volume that gives a chapter
author everything they need, plus an anonymous picture of where the volume as
a whole stands. The volume editors maintain it in a **Settings** tab of the
volume. The page pulls together:

- metadata from the book submission (title, series, abstract, volume editors),
- the proposal's concept and the chapter titles,
- information that only the plugin stores (timeline, author guidelines,
  downloads, announcement, contact),
- computed progress counts.

## Goals

1. One page per volume, readable by its chapter authors (registered or still
   only invited) and its volume editors, with the content shown in the mockup.
2. A Settings tab where volume editors edit the plugin-held information.
3. A timeline of milestones, one of which is the chapter deadline; changing it
   moves the deadlines of chapters that still use the volume deadline.
4. Progress counts by stage, without chapter or author names.
5. An announcement on the page, optionally emailed to the authors.

## Non-goals

- Editing book metadata from the plugin. Book fields are shown read-only with
  a link to the book workflow.
- A public (unauthenticated, keyless) volume page or catalog integration.
- Multilingual settings texts. The volume has one working language; texts are
  stored as entered (see "Calls made by Claude").
- An announcement archive with comments or threads; this is not a forum.
- Per-chapter guidelines. Individual chapter deadlines stay as they are today.

## Anti-goals (would count as failure even if it works)

- Revealing which chapter or which author is late, in review, declined or
  withdrawn. Counts only; closed chapters are not counted at all.
- Exposing the page, its files or the chapter list to anyone without either a
  valid link key of this volume or a volume-editor/manager role on it.
- A second, diverging copy of book metadata.
- An announcement email that bypasses `Mailer` (suppression, one recipient per
  message, audit log).

## Constraints

- OMP 3.6, PHP 8.2+, plugin conventions: Smarty templates with the inline
  `ocm*` styles, plain POST forms with CSRF, repositories over the query
  builder, `ocm_*` tables created/upgraded idempotently in
  `OcmSchemaMigration` with a bumped `SCHEMA_VERSION` (to 3).
- Volume editors are *authors* of the book, not its editors, in core terms
  (`VolumeEditors`). Nothing may depend on them having editorial permissions
  on the book.
- Presses may restrict site access to logged-in users; the invited-author
  path must work there, as the chapter link does
  (`OmpCollectionManagerPlugin::exemptChapterLinks`).
- All author mail goes through `classes/Mailer.php`.
- English and German locale files must both get the new keys.

## Approaches considered

**A. Plugin pages and plugin tables (chosen).** Smarty page and settings tab
like the chapters board; settings in plugin tables; files through OMP's file
service. Least new machinery, matches the plugin, no extra permissions needed.

**B. Vue settings forms with a plugin API.** Same storage as A, but the
settings tab uses PKP's FormComponent through a new plugin API endpoint. Looks
native, but adds a JS build step and an API layer the plugin does not have —
about twice the work for looks.

**C. Store in the book.** Custom publication fields via the schema hook and
files in the book's submission document library. Reuses core storage, but
publications are versioned and published (internal author guidance would end
up in public metadata), and volume editors, being book authors, likely cannot
manage the document library.

Christian picked **A**.

## Decisions made with Christian

- Content and layout of the author page and the settings tab as in the mockup.
- The page is not public: chapter authors and volume editors (and press
  managers) only.
- **Invited authors who have not registered yet can see the page through
  their personal link.** It helps them decide whether to accept.
- Book metadata is read-only on the plugin side.
- Approach A.

## Design

### Access and URLs

All under the existing page `ompCollectionManager`.

| URL | Who | Layout |
| --- | --- | --- |
| `about/{linkKey}` | chapter author (invited or registered) | frontend, like `chapter.tpl` |
| `volume/{bookId}` | volume editors, managers — existing board, now with tabs | backend |
| `volumePage/{bookId}` | volume editors, managers — "Volume page" tab, preview | backend |
| `volumeSettings/{bookId}` (GET, POST) | volume editors, managers | backend |
| `volumeFile/{linkKey or bookId}/{fileId}` | same as the page it is linked from | download |
| `volumeCalendar/{linkKey}` | chapter author | `.ics` download |

Rules for `about/{linkKey}`:

- Key unknown, chapter missing, or the volume not in `collection`/`complete`
  → the existing invalid-link message.
- Key belongs to an **unregistered** chapter user → page shown without login.
  The op joins `ChapterHandler::LOGIN_EXEMPT_OPS` (and so does
  `volumeFile` when called with a link key). Unlike the chapter link, it does
  **not** mark the link as opened and does not change the contribution state:
  reading about the volume is not responding to the invitation.
- Key belongs to a **registered** chapter user → same rule as the chapter
  page: the visitor must be logged in as that user, otherwise the
  login-required message with a login link.
- Key of a settled chapter (declined, withdrawn, or chapter submission
  declined) → the existing `chapter.closed` message, as on the chapter page.

The backend ops reuse `VolumeHandler::proposalFor()` (volume editors and press
managers, collection phases only). Saving settings is allowed to both.

Links to the page:

- chapter page (`chapter.tpl`): "About this volume" link near the book title;
- account setup page (`setupAccount.tpl`): "Read about the volume" link, so an
  invitee can look before creating an account;
- invitation email: new template variable `volumePageUrl`, added to the
  English and German `OCM_CHAPTER_INVITATION` bodies.

### Page content (author view)

Top to bottom, as in the mockup:

1. Series, title, "Edited by …" — from the book's current publication:
   series, full title, and every contributor with the Editor flag
   (`Author::getIsEditor()`) in the publication's contributor list, with or without
   a user account, in contributor order. If there is none, the line and the
   sidebar box are omitted. (Not `VolumeEditors::forBook()`, which returns
   user accounts and falls back to the submitter; that stays the rule for
   *access*, not for display.)
2. **Your chapter** box — chapter number and title, status pill (same label
   logic as the chapter page), the chapter's own deadline and days left, and
   "Open my chapter page". Shown only on `about/{linkKey}`.
3. **Announcement** — the current one with date and author, if any. Earlier
   ones collapsed below it.
4. **Where the volume stands** — total chapters (excluding closed) and one
   segmented bar with counts per board column:
   Invitation → "not started", Writing → "being written or revised",
   Review → "in review", Accepted → "accepted". The Closed column is left out
   of both the bar and the total. Computed from `VolumeOverview::board()`.
   Hidden if the editors turn it off.
5. **Timeline** — milestones in their order. Milestones with a date before
   today are "done"; the first one dated today or later is "now" and labelled
   "you are here"; milestones without a real date (e.g. "Autumn 2027") are
   neither. "Add to calendar" exports dated milestones as an `.ics` file.
6. **Author guidelines** — a fact list of the filled-in fields only (empty
   fields are omitted), the citation style with its CSL link if a known style
   was picked, then the house-style notes.
7. **About the volume** — book abstract, proposal concept, and optionally the
   table of contents (chapter number and title, optionally author names).
   Closed chapters are left out of the table of contents.
8. Sidebar: volume editors (name, affiliation), "Message the editors" (see
   below), next deadline (the "now" milestone, big number of days), downloads,
   contact text.

"Message the editors" links to the chapter submission's discussion if the
chapter has one, the same target as the chapter page's existing "Discussions
with the editors" button; otherwise it is a `mailto:` to the contact text's
address if one is set, otherwise it is not shown. (No new messaging feature.)

The backend **Volume page** tab renders the same content partial without the
"Your chapter" box, as a preview of what authors see.

### Settings tab

Backend page with the tab bar Chapters | Volume page | Settings (added to
`volume.tpl` too) and six sections, each its own form and Save button:

- **From the book** — read-only list (title, series, volume editors,
  abstract, keywords, proposal concept) and "Edit in book workflow" (the same
  URL the board already computes for the user).
- **Timeline** — rows of date, label and a "chapter deadline" radio; add,
  remove, reorder (up/down buttons; no drag and drop). The date field accepts
  either `YYYY-MM-DD` or free text. The chapter-deadline row must have a real
  date. Checkbox "Also move the deadline of chapters that still use the old
  volume deadline", with the counts in its label.
- **Author guidelines** — length, language, citation style (preset select +
  "Other"), citation notes, abstract & keywords, file format, figures,
  licence, review process, house-style notes (multi-line), contact.
- **Downloads** — list with label, replace, delete; upload with a label.
  Accepted extensions as for chapter uploads plus `csl`, `dotx`, `ott`; size
  limit as configured for the press.
- **Announcement** — text, "Publish" replaces the current announcement and
  keeps the previous one in the history; checkbox "Also email it to all
  chapter authors".
- **Visibility** — show progress counts (default on), show table of contents
  (default on), show author names in it (default off).

Invited authors always see the page through their link; this is not a
setting (decided above).

### Chapter deadline

The milestone marked as chapter deadline replaces
`ocm_proposals.deadline_default` as the source of truth. To keep existing code
working, saving the timeline **writes the marked date through** to
`deadline_default`; `ChapterMaterializer`, `VolumeAdopter` and the board keep
reading `deadline_default` unchanged.

On first use (no milestones stored yet), the Timeline form is prefilled with
one milestone "Chapter deadline" carrying `deadline_default`, marked as the
chapter deadline, so nothing changes until an editor saves. If
`deadline_default` is empty (common for adopted volumes), the prefilled row
has no date and is **not** marked. Marking a chapter-deadline milestone is
optional: a timeline without one is valid and leaves `deadline_default` and
the chapter deadlines untouched.

"Move chapters that still use the old volume deadline": a chapter is
considered to use the volume deadline when its `ocm_chapter_state.deadline`
equals the previous `deadline_default` **or is empty** (a chapter without a
deadline of its own follows the volume), its contribution is before
`delivered`, and it is not settled. Only chapters with a different, non-empty
date count as having an individual deadline. Those get the new date via
`ChapterStateRepository::setDeadline()`; `reminder_sent` is reset for them so
the planned reminder fires for the new date. Chapters with a different date
are left alone.

### Announcement email

New mailable `VolumeAnnouncement` (template key `OCM_VOLUME_ANNOUNCEMENT`,
English and German) with variables `authorName`, `bookTitle`,
`announcement`, `volumePageUrl`. Sent with `Mailer::sendEditorApproved()`.

Recipients: chapter users of chapters that are not settled, who have an email
address **and have already been invited** (an `invitation` row in
`ocm_email_log` for the chapter). Authors not invited yet are skipped, so an
announcement never becomes someone's first contact. Recipients are
deduplicated by email address: an author of two chapters gets one message,
with the `about/{linkKey}` URL of their lowest-numbered chapter; the log row
carries that chapter. The checkbox label shows the number of recipients. Suppression
and logging as for invitations; the log event is `volume_announcement`.

### Data model (schema version 3)

```text
ocm_volume_settings
  submission_id   bigint   book submission
  setting_name    string(255)
  setting_value   mediumText
  primary (submission_id, setting_name)

  setting_name values:
    guidelines.length, guidelines.language, guidelines.citationStyle
    (preset key or "other"), guidelines.citationNotes, guidelines.abstract,
    guidelines.fileFormat, guidelines.figures, guidelines.licence,
    guidelines.review, guidelines.houseStyle, contact,
    visibility.progress, visibility.toc, visibility.tocAuthors ("1"/"0")

ocm_volume_milestones
  milestone_id     bigint pk
  submission_id    bigint
  seq              int
  label            string(255)
  date             date nullable       real date, if given
  date_text        string(64) nullable shown when date is null
  is_chapter_deadline boolean
  index (submission_id, seq)

ocm_volume_files
  volume_file_id   bigint pk
  submission_id    bigint
  file_id          bigint              core files table (FileService)
  label            string(255)
  original_name    string(255)
  seq              int
  date_uploaded    datetime
  uploaded_by      bigint

ocm_volume_announcements
  announcement_id  bigint pk
  submission_id    bigint
  body             text
  date_posted      datetime
  posted_by        bigint
  emailed          boolean
  index (submission_id, date_posted)
```

New repositories alongside the existing ones: `VolumeSettingsRepository`,
`MilestoneRepository`, `VolumeFileRepository`, `AnnouncementRepository`, and a
`VolumePage` class that assembles the page's view model (book metadata,
proposal concept, progress counts, timeline states, guidelines, files) for
both the frontend and the backend preview, so the two cannot drift.

Deleting a file removes the row and the core file. Removing a book's proposal
(`ProposalRepository::delete()`) also deletes its volume rows and files.

### Citation style presets

A small fixed list in code with the label shown and the CSL link
(Zotero style repository URL): Chicago notes-bibliography, Chicago
author-date, APA 7th, Harvard (Cite Them Right), MLA 9th, OSCOLA, plus
"Other". "Other" shows the citation notes only. A `.csl` file uploaded under
Downloads covers house styles.

### Localization

New keys in `locale/en/locale.po` and `locale/de/locale.po`; email templates
in both `emails.po`. Button and section labels as in the mockup.

### Tests and fixtures

- `dev/LifecycleFixture.php` fills the settings of *Rivers, Rights and Rules*
  (timeline, guidelines, one download, one announcement) so the page is
  demonstrable.
- Unit tests for the pure parts: timeline state (done / now / undated),
  progress counting from board columns (closed excluded), the
  "uses the volume deadline" rule.
- Manual check in the dev press: invited link without login (also with
  restricted site access), registered author logged in / logged out, volume
  editor, press manager, a user of another volume (must be refused), file
  download through each path, announcement email in the log.

### Documentation

- `docs/volume-editors.md`: a section on the Settings tab and the volume page,
  with screenshots.
- `docs/workflow.md`: new ops in the actors table, schema version 3 tables in
  the data model, the deadline write-through rule, implementation-status row.
- README quickstart: mention the volume page for `fxch05`.

## Calls made by Claude (please check)

1. Press managers can edit the settings, not only volume editors.
2. Settings texts are single-language, stored as entered.
3. Visiting the volume page does not mark the invitation as opened.
4. Authors of declined/withdrawn chapters no longer see the page.
5. "Uses the volume deadline" is inferred by date equality; there is no flag.
6. Milestone order is manual (seq), not sorted by date; free-text dates allowed
   except for the chapter-deadline milestone.
7. "Message the editors" reuses the discussion link or a `mailto:`; no new
   messaging.
8. `.ics` export of dated milestones is in scope (small).
9. Announcement history is shown collapsed; only the latest is prominent.
10. Chapters without a deadline follow the volume deadline when it changes;
    marking a chapter-deadline milestone is optional.
11. Announcement emails go only to already-invited authors, one per person.
12. "Edited by" shows the publication's volume-editor contributors, not the
    accounts used for access; omitted if there are none.

## Left to the builder

- Exact OMP 3.6 FileService calls for storing and streaming files.
- Form markup details, validation messages, CSS within the `ocm` styles.
- How the tab bar is shared between `volume.tpl` and the new templates.
- Exact Zotero style-repository URLs for the presets.
