# Workflow

This document describes how the Collection Manager plugin moves a book from a
proposal to a collected set of chapters. It is derived from the code in
`classes/`, `pages/` and `OcmSchemaMigration.php`; the design rationale is in
[issue #1](https://github.com/cboulanger/omp-collection-manager/issues/1).

The plugin layers a **proposal pipeline** in front of the normal OMP workflow.
The book itself stays a native OMP `Submission`; the plugin keeps its own state
in `ocm_*` tables keyed by `submission_id` / `chapter_id`.

## Actors and entry points

| Actor | Entry point | Handler |
| --- | --- | --- |
| Press manager / site admin | `/{press}/ompCollectionManager/proposals` | `ProposalHandler::proposals()` |
| Press manager / site admin | `POST /{press}/ompCollectionManager/accept` | `ProposalHandler::accept()` |
| Press manager / site admin | `POST /{press}/ompCollectionManager/send` | `ProposalHandler::send()` |
| Chapter author | `/{press}/ompCollectionManager/chapter/{linkKey}` | `ChapterHandler::chapter()` |
| Chapter author (also before registering) | `/{press}/ompCollectionManager/about/{linkKey}` | `VolumePageHandler::about()` |
| Chapter author | `/{press}/ompCollectionManager/volumeFile/key/{linkKey}/{id}`, `volumeCalendar/{linkKey}` | `VolumePageHandler` |
| Volume editor / press manager | `/{press}/ompCollectionManager/volume/{bookId}` (chapters board) | `VolumeHandler::volume()` |
| Volume editor / press manager | `/{press}/ompCollectionManager/volumePage/{bookId}`, `volumeSettings/{bookId}`, `POST saveVolumeSettings`, `volumeFile/book/{bookId}/{id}` | `VolumeSettingsHandler`, `VolumePageHandler::volumeFile()` |

Routing happens in `OmpCollectionManagerPlugin::loadPageHandler()`: the
`LoadHandler` hook maps the page `ompCollectionManager` to `ProposalHandler`,
`VolumeHandler`, `VolumePageHandler` or `VolumeSettingsHandler` by their `OPS`
constants, and to `ChapterHandler` for everything else. All handlers require a
context (`ContextRequiredPolicy`); the proposal ops additionally check for
`ROLE_ID_MANAGER` / `ROLE_ID_SITE_ADMIN`.

### Volume page access

`classes/volume/VolumeAccess.php` holds both rules:

- `manageable()`: the board, the Volume page and Settings tabs and the
  `volumeFile/book/…` downloads are for the book's volume editors and press
  managers, in the phases `collection` and `complete`.
- `byLinkKey()`: `about/{linkKey}`, `volumeFile/key/…` and `volumeCalendar/…`
  resolve a chapter link. An unregistered link key is enough (these ops are
  exempt from "restrict site access", like the chapter link); a registered
  one needs the login of that user. Links of chapters in the Closed column
  get the closed message. Unlike the chapter link, reading the volume page
  does not mark the invitation as opened.

A download is served only if the file belongs to the book the link or ID
resolved to.

### Volume deadline

The timeline milestone marked as chapter deadline is written through to
`ocm_proposals.deadline_default` (`DeadlineMover`), so the materializer,
`VolumeAdopter` and the board keep reading that column. When the editor asks
to move chapters, every chapter that is open, before delivery (no chapter
submission) and *follows* the old volume deadline gets the new date and its
reminders restarted (`ChapterState::resetReminders()`: `reminder_sent`, `overdue_count` and `last_overdue` cleared). Saving another deadline on the chapter page does the same. A chapter follows the volume deadline when its own
deadline is empty or equal to the old `deadline_default`
(`DeadlineFollow::follows()`); there is no flag. The timeline and the moved
deadlines are saved in one transaction.

On an author's volume page and calendar, `Timeline::personal()` shows the
chapter's own deadline where it differs from the volume's: it replaces the
date of the chapter-deadline milestone or, if none is marked, is inserted in
date order.

## End-to-end pipeline

Solid boxes are implemented; dashed boxes and dashed arrows are specified but
not built yet (see [Implementation status](#implementation-status)).

```mermaid
flowchart TD
    subgraph proposal["1. Proposal (planned)"]
        A1["Editor creates a book submission<br/>in the OMP submission wizard"]:::planned
        A2["Proposal section: concept, outline,<br/>proposed chapters (title, abstract,<br/>author name + email, sample file)"]:::planned
        A3["ProposalRepository::create()<br/>+ replaceChapters()<br/>phase = proposal"]:::planned
        A1 -.-> A2 -.-> A3
    end

    subgraph review["2. Proposal review (planned)"]
        B1["Reviewers see concept, outline and<br/>sample chapters only"]:::planned
        B2["No author-facing email<br/>in this phase"]:::planned
        B1 --- B2
    end

    subgraph decision["3. Decision"]
        C1["Press manager opens<br/>/ompCollectionManager/proposals"]
        C2["POST accept<br/>(proposalId, decisionNote)"]
        C3["ProposalWorkflow::accept()"]
        C1 --> C2 --> C3
    end

    subgraph materialize["4. Materialization"]
        D1["ChapterMaterializer::materialize()<br/>one DB transaction"]
        D2["submission_chapters<br/>+ submission_chapter_authors"]
        D3["ocm_chapter_users<br/>(one link key per author)"]
        D4["ocm_chapter_state<br/>status = invited, deadline"]
        D5["ocm_proposed_chapters.chapter_id<br/>set (idempotent re-run)"]
        D1 --> D2 --> D3 --> D4 --> D5
    end

    subgraph invite["5. Invitation"]
        E1["recordDecision()<br/>phase = collection"]
        E2["proposalAccepted.tpl<br/>shows one-click links"]
        E3["POST send"]
        E4["Mailer::sendEditorApproved()<br/>one ChapterInvitation per author"]
        E5["ocm_email_log"]
        E1 --> E2 --> E3 --> E4 --> E5
    end

    subgraph onboarding["6. Author onboarding"]
        F1["Author opens<br/>/chapter/{linkKey}"]
        F2["Account setup:<br/>username + password"]
        F3["User created in AUTHOR group,<br/>linked in ocm_chapter_users"]
        F4["chapter.tpl:<br/>stepper, task, deadline"]
        F1 --> F2 --> F3 --> F4
    end

    subgraph collection["7. Chapter collection and review"]
        G1["Author uploads v1 on chapter.tpl<br/>ChapterSubmissionSpawner"]
        G2["Hidden chapter submission<br/>(core workflow, volume editors decide)"]
        G3["Core internal / external review,<br/>revisions uploaded on chapter.tpl"]
        G4["Core decision: accept / decline"]
        G5["Chapters board<br/>/ompCollectionManager/volume/{bookId}"]
        G6["ChapterRollUp: accepted files<br/>copied into the book, phase = complete"]
        G1 --> G2 --> G3 --> G4 --> G5 --> G6
    end

    subgraph reminders["8. Reminders"]
        H1["ChapterRemindersTask<br/>checked every minute, works once a day"]
        H2["ChapterReminders + ReminderSchedule::due()"]
        H3["Mailer::sendAutomaticReminder()<br/>the only automatic email"]
        H1 -.-> H2 -.-> H3
    end

    A3 -.-> B1
    B2 -.-> C1
    C3 --> D1
    D5 --> E1
    E5 --> F1
    F4 --> G1
    F4 -.-> H1
    H3 -.-> G1

    classDef planned stroke-dasharray: 5 5,fill:#f6f6f6,color:#555
```

## Proposal phase state machine

`classes/Phase.php` owns the proposal-level state and the only allowed
transitions. `ProposalRepository::setPhase()` calls `Phase::assertTransition()`;
`recordDecision()` writes the phase directly.

```mermaid
stateDiagram-v2
    [*] --> proposal
    proposal --> review : editor opens proposal review
    proposal --> decision : decide without review
    review --> decision : reviews complete
    decision --> collection : accept
    decision --> declined : decline
    decision --> proposal : send back for revision
    collection --> complete : roll-up (every chapter accepted or closed)
    declined --> [*]
    complete --> [*]
```

Notes:

- `Phase::isCollectionPhase()` is true for `collection` and `complete`;
  `ProposalHandler::send()` requires exactly `collection`.
- `ProposalWorkflow::accept()` and `decline()` move an undecided proposal
  (`proposal` or `review`) to `decision` first, then check the transition.
- Chapter review has no phase of its own: each chapter is reviewed in its own
  chapter submission, so the volume stays in `collection` until the roll-up.

## Accepting a proposal

```mermaid
sequenceDiagram
    autonumber
    actor PM as Press manager
    participant PH as ProposalHandler
    participant WF as ProposalWorkflow
    participant CM as ChapterMaterializer
    participant DB as Database
    participant ML as Mailer
    actor AU as Chapter author

    PM->>PH: POST /ompCollectionManager/accept
    PH->>PH: isPost + CSRF + press-manager check
    PH->>WF: accept(proposal, editorId, decisionNote)
    WF->>CM: materialize(proposal)
    CM->>DB: transaction per proposed chapter
    Note over CM,DB: chapter, author, chapter author link,<br/>ocm_chapter_users, ocm_chapter_state,<br/>ocm_proposed_chapters.chapter_id
    WF->>DB: recordDecision() → phase = collection
    WF->>DB: create ChapterUser per chapter author
    WF-->>PH: chapterIds + link keys of unregistered authors
    PH-->>PM: proposalAccepted.tpl (links + send form)

    PM->>PH: POST /ompCollectionManager/send
    PH->>PH: phase must be collection
    loop every non-terminal chapter
        loop every chapter user
            PH->>ML: sendEditorApproved(ChapterInvitation, [author])
            ML->>DB: ocm_email_log row
            ML->>AU: one email, one recipient
        end
    end
    PH-->>PM: proposalSent.tpl (sent count, suppression notice)
```

Materialization details (`ChapterMaterializer::materialize()`):

- A proposed chapter that already has `chapter_id` is skipped, so re-running is
  safe.
- The author is resolved by email: an existing user is reused
  (`newAuthorFromUser()`), otherwise a new author row is created from
  `author_name` / `author_email`.
- `ocm_chapter_state` is created with `contribution = invited` and the proposal's
  `deadline_default` as the chapter deadline.
- Authors whose email already matched a user are linked immediately, so
  `ProposalWorkflow::accept()` returns no link key for them.

## Chapter lifecycle

Every chapter has two tracks, combined by `VolumeOverview` into a `ChapterRow`:

- the **contribution** track (`ocm_chapter_state.contribution`, plugin): from
  the invitation to the delivery of the first version;
- the **review** track (`ChapterReviewStatus`, core): the stage and review
  round status of the chapter's hidden submission, from delivery to the
  editors' decision.

```mermaid
stateDiagram-v2
    [*] --> invited
    invited --> opened : link opened
    opened --> committed : account created
    invited --> committed : existing account linked
    committed --> writing : author opens chapter page
    invited --> declined : author declines
    opened --> declined : author declines
    committed --> withdrawn : author withdraws
    writing --> withdrawn : author withdraws
    writing --> delivered : v1 uploaded, chapter submission spawned
    delivered --> [*]
    declined --> [*]
    withdrawn --> [*]
```

After `delivered`, the chapter submission follows core: submission stage →
internal and/or external review rounds (revisions uploaded from the author's
chapter page go into the open round) → accept (copyediting) or decline. The
chapters board places each chapter in a column:

| Column | Rule |
| --- | --- |
| Invitation | `invited`, `opened`, `committed` |
| Writing | `writing`, or the review is waiting for the author (revisions requested, resubmit) |
| Review | delivered and the editors or reviewers have the next step |
| Accepted | chapter submission accepted (copyediting stage or later) |
| Closed | `declined`, `withdrawn`, or chapter submission declined |

`ChapterState::wantsReminders()` is true before delivery with
`reminders_paused = false`. `ReminderSchedule` decides from the state and the
chapter's effective deadline what is due: one reminder (`reminder_sent`) 14
days before the deadline, then overdue reminders (`overdue_count`,
`last_overdue`) the day after it and every 14 days, at most 3. A deadline
that has already passed gets no pre-deadline reminder.

`ChapterRemindersTask` is registered through `HasTaskScheduler`. OMP's web
task runner only starts a task in a minute it is due, so the task is
scheduled every minute and works once a day: the first run of a day writes
the site-level plugin setting `remindersLastRun` before it sends anything.
`ChapterReminders` runs in each press where the plugin is enabled, with the
press's primary locale, and sends to every author of the chapter whose
invitation was sent (not suppressed) at least 7 days earlier. The state is
marked once per chapter if at least one author was sent to or logged as
suppressed, so a second run sends nothing. Mail log events:
`chapter_reminder`, `chapter_overdue`. Templates: `OCM_CHAPTER_REMINDER`,
`OCM_CHAPTER_OVERDUE` (mailables `ChapterReminder`,
`ChapterOverdueReminder`, without the `Sender` trait: From is the press
contact, no Cc, Reply-To the correspondence list).

## One-click link resolution

`ChapterHandler::chapter()` resolves `/{press}/ompCollectionManager/chapter/{key}`
in a fixed order. The link is durable: it keeps working after registration.

```mermaid
flowchart TD
    A["GET /chapter/{linkKey}"] --> B{"link_key known?"}
    B -- no --> X["chapter.link.invalid"]
    B -- yes --> C{"chapter exists?"}
    C -- no --> X
    C -- yes --> D["markOpened()<br/>date_first_opened"]
    D --> E{"logged in as the<br/>mapped user?"}
    E -- yes --> P["chapter.tpl<br/>title, status, deadline"]
    E -- no --> F{"account already linked?"}
    F -- yes --> L["chapter.loginRequired<br/>+ login URL with source"]
    F -- no --> G{"another user logged in?"}
    G -- yes --> H{"email matches<br/>author email?"}
    H -- yes --> I["attachUser()<br/>redirect to same link"]
    H -- no --> W["chapter.wrongUser"]
    G -- no --> J{"POST?"}
    J -- no --> S["setupAccount.tpl"]
    J -- yes --> K{"CSRF ok and<br/>all fields filled?"}
    K -- no --> S2["setupAccount.tpl<br/>+ incomplete error"]
    K -- yes --> M{"author email already<br/>has an account?"}
    M -- yes --> N["chapter.existingAccount<br/>+ login link"]
    M -- no --> O{"username taken?"}
    O -- yes --> S3["setupAccount.tpl<br/>+ usernameTaken error"]
    O -- no --> Q["create user, add to AUTHOR group,<br/>attachUser(), Validation::login()"]
    Q --> P
```

## Email gateway policy

All chapter-author mail goes through `classes/Mailer.php`. There are exactly two
entry points, and the gateway enforces one recipient per message plus an audit
row for every attempt, including suppressed ones.

```mermaid
flowchart TD
    A["sendEditorApproved()"] --> D["dispatch(editorApproved = true)"]
    B["sendAutomaticReminder()"] --> D2["dispatch(automatic = true)"]
    D --> G{"editorApproved or automatic?"}
    D2 --> G
    G -- no --> T["throw EditorApprovalRequiredException"]
    G -- yes --> S["read emailsSuppressed setting"]
    S --> R["drop recipients without an email address"]
    R --> L["for each recipient"]
    L --> LOG["write ocm_email_log row"]
    LOG --> SUP{"suppressed?"}
    SUP -- yes --> SKIP["not delivered"]
    SUP -- no --> TPL{"email template found?"}
    TPL -- no --> LOG2["log again as suppressed, skip"]
    TPL -- yes --> SEND["set subject, body, sender<br/>Mail::send() to exactly one recipient"]
```

The press-wide `emailsSuppressed` plugin setting stops delivery for both entry
points; suppressed attempts are still logged with `suppressed = true`.

Mail that core sends about a chapter submission (review requests, reviewer
reminders, decisions composed by an editor) does not pass `Mailer`. The
`ChapterEmailPolicy` listener on `MessageSendingFromContext` covers it: the
same suppression setting stops it, Cc and Bcc are removed when a chapter
author is a recipient (R3), and each recipient is logged with event
`chapter_workflow`, the book and the chapter. Core's automatic submission
acknowledgement never fires, because the chapter submission is created without
`Repo::submission()->submit()` (R1, R2).

## Data model

Plugin tables are prefixed `ocm_`. Core OMP tables are shown for context.

```mermaid
erDiagram
    submissions ||--|| ocm_proposals : "submission_id"
    ocm_proposals ||--o{ ocm_proposed_chapters : "proposal_id"
    ocm_proposed_chapters }o--o| submission_chapters : "chapter_id after acceptance"
    submission_chapters ||--o{ submission_chapter_authors : "chapter_id"
    submission_chapters ||--|| ocm_chapter_state : "chapter_id"
    submission_chapters ||--o{ ocm_chapter_users : "chapter_id"
    submission_chapters ||--o| ocm_chapter_submissions : "chapter_id"
    ocm_chapter_submissions ||--|| submissions : "submission_id (chapter submission)"
    ocm_chapter_users }o--|| authors : "author_id"
    ocm_chapter_users }o--o| users : "user_id after registration"
    ocm_proposals ||--o{ ocm_email_log : "submission_id"
    submission_chapters ||--o{ ocm_email_log : "chapter_id"
    submissions ||--o{ ocm_volume_settings : "submission_id"
    submissions ||--o{ ocm_volume_milestones : "submission_id"
    submissions ||--o{ ocm_volume_files : "submission_id"
    submissions ||--o{ ocm_volume_announcements : "submission_id"
    ocm_volume_files }o--|| files : "file_id"

    ocm_proposals {
        bigint proposal_id PK
        bigint submission_id UK
        text concept "localized JSON"
        longtext outline "localized JSON"
        string phase
        date deadline_default
        datetime date_submitted
        datetime date_decided
        bigint decided_by
        text decision_note
    }

    ocm_proposed_chapters {
        bigint proposed_chapter_id PK
        bigint proposal_id FK
        int seq
        text title "localized JSON"
        longtext abstract "localized JSON"
        string author_name
        string author_email
        bigint sample_file_id
        bigint chapter_id FK
    }

    ocm_chapter_users {
        bigint chapter_user_id PK
        bigint chapter_id FK
        bigint author_id FK
        bigint user_id FK
        bigint invitation_id
        string link_key UK
        datetime date_invited
        datetime date_first_opened
        datetime date_registered
    }

    ocm_chapter_state {
        bigint chapter_id PK
        string contribution
        date deadline
        datetime reminder_sent
        int overdue_count
        datetime last_overdue
        boolean reminders_paused
        datetime declined_at
        datetime cancelled_at
    }

    ocm_email_log {
        bigint log_id PK
        string event
        string mailable
        string recipient
        bigint sent_by
        datetime date_sent
        boolean suppressed
        bigint submission_id
        bigint chapter_id
    }

    ocm_chapter_submissions {
        bigint chapter_id PK
        bigint submission_id UK
        bigint book_submission_id
        datetime date_spawned
        datetime date_rolled_up
        bigint rolled_up_file_id
    }

    ocm_volume_settings {
        bigint submission_id PK
        string setting_name PK
        mediumtext setting_value
    }

    ocm_volume_milestones {
        bigint milestone_id PK
        bigint submission_id
        int seq
        string label
        date date
        string date_text "shown when date is null"
        boolean is_chapter_deadline
    }

    ocm_volume_files {
        bigint volume_file_id PK
        bigint submission_id
        bigint file_id FK
        string label
        string original_name
        int seq
        datetime date_uploaded
        bigint uploaded_by
    }

    ocm_volume_announcements {
        bigint announcement_id PK
        bigint submission_id
        text body
        datetime date_posted
        bigint posted_by
        boolean emailed
    }
```

The `ocm_volume_*` tables (schema version 3) belong to the volume page.
`ProposalRepository::delete()` removes them together with the proposal, and
the stored files with them. Volume files are core `files` rows stored in the
book's directory, `presses/{contextId}/monographs/{bookId}/volume/`. Setting names in `ocm_volume_settings` are listed
in `VolumeSettingsRepository::KEYS`; an empty value has no row.

A chapter submission is an ordinary OMP submission (work type authored work,
title = chapter title, subtitle "Chapter n of …"). Core review rounds,
review assignments, files, discussions and decisions all belong to it; the
plugin only stores the link. `Submission::Collector` is hooked so chapter
submissions stay out of editorial dashboard lists, while authors, reviewers
and lookups by ID still find them.

The editors of a chapter submission are the book's volume editors, assigned
by `VolumeEditors` through a per-press "Volume Editor" group with the
sub-editor role (core only lets manager and sub-editor groups take
decisions). Press managers and series editors act on the proposal and the
book, and are not assigned to chapter submissions.

## Implementation status

| Step | State | Where |
| --- | --- | --- |
| Schema and plugin settings | done | `OcmSchemaMigration.php` (version 3) |
| Proposal / proposed chapter persistence | done | `ProposalRepository.php` |
| Proposal phase state machine | done | `Phase.php` |
| Accepting and declining a proposal | done | `ProposalWorkflow.php`, `ProposalHandler.php` |
| Chapter materialization | done | `ChapterMaterializer.php` |
| One-click links and account setup | done | `ChapterUserRepository.php`, `ChapterHandler.php` |
| Editor-approved invitation email | done | `ProposalHandler::send()`, `Mailer.php` |
| Chapter upload, hidden chapter submission | done | `ChapterHandler::chapterUpload()`, `ChapterSubmissionSpawner.php` |
| Chapter review (internal and external) | done, in core | chapter submission workflow |
| Author decline / withdraw | done | `ChapterHandler::chapterRespond()` |
| Chapters board | done | `VolumeHandler.php`, `volume.tpl` |
| Email rules on core mail | done | `ChapterEmailPolicy.php` |
| Roll-up into the book | done | `ChapterRollUp.php` |
| Volume page and volume settings (timeline, guidelines, downloads, announcements) | done | `classes/volume/`, `VolumePageHandler.php`, `VolumeSettingsHandler.php` |
| Proposal submission wizard | open | — |
| Deadline reminders | done | `ReminderSchedule.php`, `ChapterReminders.php`, `task/ChapterRemindersTask.php` |
| Editor settings and notifications | open | — |
