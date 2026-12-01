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

Routing happens in `OmpCollectionManagerPlugin::loadPageHandler()`: the
`LoadHandler` hook maps the page `ompCollectionManager` to `ProposalHandler` for
the ops `proposals`, `accept` and `send`, and to `ChapterHandler` for everything
else. Both handlers require a context (`ContextRequiredPolicy`); the proposal
ops additionally check for `ROLE_ID_MANAGER` / `ROLE_ID_SITE_ADMIN`.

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
        F4["chapter.tpl:<br/>title, status, deadline"]
        F1 --> F2 --> F3 --> F4
    end

    subgraph collection["7. Chapter collection (planned)"]
        G1["Upload v1"]:::planned
        G2["Chapter review round"]:::planned
        G3["Revision requested / uploaded"]:::planned
        G4["Chapter reviewed"]:::planned
        G1 -.-> G2 -.-> G3 -.-> G4
    end

    subgraph reminders["8. Reminders (planned)"]
        H1["Daily scheduled task"]:::planned
        H2["ChapterStateRepository::getDueReminders()"]:::planned
        H3["Mailer::sendAutomaticReminder()<br/>the only automatic email"]:::planned
        H1 -.-> H2 -.-> H3
    end

    A3 -.-> B1
    B2 -.-> C1
    C3 --> D1
    D5 --> E1
    E5 --> F1
    F4 -.-> G1
    G4 -.-> H1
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
    decision --> proposal : send back for revision
    collection --> chapterReview : chapters submitted
    chapterReview --> collection : revision requested
    chapterReview --> complete : all chapters accepted
    complete --> [*]
```

Notes:

- `Phase::isCollectionPhase()` is true for `collection`, `chapterReview` and
  `complete`; `ProposalHandler::send()` requires exactly `collection`.
- There is no `declined` phase in the code yet, so declining a proposal is not
  implemented (the spec has it).
- `ProposalWorkflow::accept()` only guards against `phase === collection`; it
  does not call `assertTransition()`.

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
- `ocm_chapter_state` is created with `status = invited` and the proposal's
  `deadline_default` as the chapter deadline.
- Authors whose email already matched a user are linked immediately, so
  `ProposalWorkflow::accept()` returns no link key for them.

## Chapter status lifecycle

`classes/ChapterState.php` defines the statuses. Only terminality is enforced in
code (`isTerminal()` → `declined`, `cancelled`, `reviewed`); the transitions
below are the intended lifecycle, not a validated state machine.

```mermaid
stateDiagram-v2
    [*] --> invited
    invited --> accepted : author accepts
    invited --> declined : author declines
    accepted --> in_progress : author starts
    accepted --> cancelled : editor cancels
    in_progress --> submitted : v1 uploaded
    in_progress --> cancelled : editor cancels
    submitted --> reviewed : review complete
    submitted --> in_progress : revision requested
    reviewed --> [*]
    declined --> [*]
    cancelled --> [*]
```

`ChapterState::wantsReminders()` is true for every non-terminal status with
`reminders_paused = false`. `ChapterStateRepository::getDueReminders()` only
selects `invited`, `accepted` and `in_progress` chapters with a deadline inside
the reminder window and no `reminder_sent` yet.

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
    submission_chapters ||--o{ ocm_chapter_review_rounds : "chapter_id"
    submission_chapters ||--o{ review_assignments : "chapter_id nullable"
    ocm_chapter_users }o--|| authors : "author_id"
    ocm_chapter_users }o--o| users : "user_id after registration"
    ocm_proposals ||--o{ ocm_email_log : "submission_id"
    submission_chapters ||--o{ ocm_email_log : "chapter_id"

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
        string status
        date deadline
        bigint v1_file_id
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

    ocm_chapter_review_rounds {
        bigint chapter_round_id PK
        bigint chapter_id FK
        int round
        int stage_id
        datetime date_notified
        datetime date_due
        datetime date_started
        datetime date_closed
    }
```

`review_assignments.chapter_id` is added by the migration as a nullable column:
`NULL` keeps the assignment at book level, a value scopes it to one chapter.

## Implementation status

| Step | State | Where |
| --- | --- | --- |
| Schema and plugin settings | done | `OcmSchemaMigration.php` |
| Proposal / proposed chapter persistence | done | `ProposalRepository.php` |
| Proposal phase state machine | done | `Phase.php` |
| Accepting a proposal | done | `ProposalWorkflow.php` |
| Chapter materialization | done | `ChapterMaterializer.php` |
| One-click links and account setup | done | `ChapterUserRepository.php`, `ChapterHandler.php` |
| Editor-approved invitation email | done | `ProposalHandler::send()`, `Mailer.php` |
| Proposal submission wizard | open | — |
| Proposal review scoping and decline | open | — |
| Chapter file upload and revisions | open | — |
| Chapter review assignment UI/API | open | — |
| Reminder scheduled task | open | `ChapterStateRepository::getDueReminders()` is ready |
| Author decline / cancel actions | open | — |
| Editor settings and notifications | open | — |
