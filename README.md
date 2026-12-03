# OMP Collection Manager

A plugin for [Open Monograph Press](https://pkp.sfu.ca/omp/) that turns a press
into a pipeline for edited volumes.

OMP normally reviews a finished book manuscript. This plugin handles the step
before that: an editor submits a **proposal** (a concept plus the list of
proposed chapters, no manuscript required), reviewers assess the outline and
composition, and — once the proposal is accepted — the editors invite the
chapter authors. Each author gets an account, a chapter page and a deadline, and
uploads their draft, reads the reviews and submits revisions there.

Design and requirements: see
[issue #1](https://github.com/cboulanger/omp-collection-manager/issues/1) and,
for chapter review, [issue #3](https://github.com/cboulanger/omp-collection-manager/issues/3).

## Quickstart: try it out

You can run a complete test press with the plugin on your own computer. You
need [Git](https://git-scm.com/) and either [Podman](https://podman.io/) or
[Docker](https://www.docker.com/). The setup script runs on macOS and Linux,
and on Windows inside WSL.

**1. Get the plugin and start the test press**

```sh
git clone https://github.com/cboulanger/omp-collection-manager.git
cd omp-collection-manager
dev/omp-dev.sh up
```

With Docker instead of Podman, run `PODMAN=docker dev/omp-dev.sh up`, and put
`PODMAN=docker` in front of the other commands below too. The first start
downloads and builds OMP and takes several minutes. Later starts are quick.

**2. Load the demo data**

```sh
dev/omp-dev.sh fixtures
```

This creates five demo volumes in different phases. One of them, *Rivers,
Rights and Rules*, has thirteen chapters, one in each stage of the chapter
lifecycle. The command ends with a table of the chapters and their sign-in
details. Run `dev/omp-dev.sh fixtures --reset` to start again from fresh
demo data.

**3. Sign in**

Open <http://localhost:8080/index.php/test/login>. All demo accounts use the
password `ompfixture`. Chapter authors work on a chapter page that they reach
through their personal one-click link. If they aren't signed in yet, the link
asks them to sign in first.

| Try it as … | Username | Where to go after signing in |
| --- | --- | --- |
| Volume editor | `fxvoled` | In the dashboard menu, **Edited volumes**, then the volume *Rivers, Rights and Rules*. This opens its chapters board. Open a chapter from its card to review it and decide on it. The **Volume page** and **Settings** tabs show and edit the page the chapter authors read. |
| Chapter author reading the volume page | `fxch05` | Chapter 5's one-click link, then **About this volume**. |
| Chapter author, still writing | `fxch05` | Chapter 5's one-click link from the table printed in step 2. Uploading a file on the chapter page sends the chapter to the volume editor. |
| Chapter author, asked for revisions | `fxch10` | Chapter 10's one-click link. The chapter page shows the shared reviews and the upload for the revised version. |
| New chapter author without an account | — | Open the one-click link of chapter 1 or 2 from the table in step 2, in a private browser window. |
| Press manager | `admin` (password `ompadmin`) | In the dashboard menu, **Edited volumes**, then **Proposals**: accept or decline the proposals that are waiting. |

[The guide for volume editors](docs/volume-editors.md) explains each step
with screenshots. Emails are not sent: they are written to the log, which
`dev/omp-dev.sh logs` shows. `dev/omp-dev.sh down` stops the test press.
[dev/README.md](dev/README.md) has the technical details.

## Documentation

- [Guide for volume editors](docs/volume-editors.md): managing the chapter
  lifecycle, from the invitations to the accepted chapters in the book, with
  screenshots.
- [Workflow](docs/workflow.md): technical description of the pipeline, its
  states and data model.

## Requirements

- OMP 3.6 (`main`; there is no 3.6 release tarball yet)
- PHP 8.2+

## Installation

Clone into the OMP plugin directory and run the install tool:

```sh
cd /path/to/omp/plugins/generic
git clone https://github.com/cboulanger/omp-collection-manager.git ompCollectionManager
php /path/to/omp/lib/pkp/tools/installPluginVersion.php \
  /path/to/omp/plugins/generic/ompCollectionManager/version.xml
```

Then enable **Collection Manager** under *Settings → Website → Plugins*.

### Adopting an existing edited volume

A volume whose chapters and chapter authors were entered in OMP before the
plugin was installed can be brought into the chapter collection. Run from
the OMP root, as the web server user:

```sh
php plugins/generic/ompCollectionManager/tools/adoptVolume.php \
  <submissionId> <username> [--deadline=YYYY-MM-DD] [--dry-run]
```

`<username>` is recorded as the person who accepted the volume. The tool puts
the volume in the collection phase, every chapter in the state "invited", and
creates one link per chapter author. It doesn't change chapters, authors or
files and sends no email: the volume editors send the invitations from the
chapters board. It lists contributors who are on no chapter and therefore get
no link. Running it again only adds what is missing.

## Translations

The plugin comes in English and German. OMP's main branch still lacks
translations for many of its own strings (several hundred in German), which
OMP would show as `##key##`. While the plugin is enabled, it shows the
English text instead. After installing or updating the plugin, clear the
data cache once (*Administration → Clear Data Caches*), because OMP caches
the texts of its editorial screens.

## Development

`dev/` contains a self-contained Podman/Docker environment (Apache, PHP 8.2,
MariaDB, OMP 3.6, a test press) with the plugin mounted live. See
[dev/README.md](dev/README.md).

## License

GNU GPL v3. See [LICENSE](LICENSE).

## Implementation status

The pipeline is built bottom-up; the parts below run in the development
environment (`dev/README.md`).

**Data model** (`OcmSchemaMigration`, `SCHEMA_VERSION = 3`): `ocm_proposals`,
`ocm_proposed_chapters`, `ocm_chapter_users`, `ocm_chapter_state` (the
contribution track: invited, opened, committed, writing, delivered, declined,
withdrawn), `ocm_chapter_submissions` (chapter → hidden chapter submission) and
`ocm_email_log`. Version 2 replaces the chapter-scoped review rounds of
version 1; see issue #3. Version 3 adds the volume page tables
`ocm_volume_settings`, `ocm_volume_milestones`, `ocm_volume_files` and
`ocm_volume_announcements`.

**Domain** (`classes/`): `Phase` state machine (proposal, review, decision,
declined, collection, complete), `ProposalWorkflow` (accept / decline),
`ChapterMaterializer`, `ChapterSubmissionSpawner` (first upload creates an
ordinary OMP submission for the chapter: chapter author as author, the volume
editors as full editors), `VolumeEditors` (see below), `ChapterReviewStatus` (reads the chapter submission's
core review round), `VolumeOverview` / `ChapterRow` (both tracks combined) and
`ChapterRollUp` (copies the newest manuscript of every accepted chapter into
the book once all chapters are accepted or closed). The volume page
(`classes/volume/`) combines the book's metadata with the editors' timeline,
guidelines, downloads and announcements.

**Who decides what**: press managers and series editors decide on the
proposal and on the submitted book; the volume editors take every decision
about the chapters. A book's volume editors are the contributors of its
current publication with the Editor contributor role who have a user account
(matched by e-mail), or, if there are none, the users who submitted the book.
Core only allows editorial decisions through a stage assignment in a group
with the manager or sub-editor role, so `VolumeEditors` creates one "Volume
Editor" group (sub-editor role) per press, adds the volume editors to it and
assigns them through it to each chapter submission of their volume, and to
nothing else. Press managers and series editors are not assigned to chapter
submissions (press managers can still open them, as they can any submission).

**Editor pages** run inside the dashboard. `BackendMenu` adds an "Edited
volumes" group to the dashboard menu, with the proposals page and the board of
every volume the user may open (press managers: all; volume editors: their
own). `/{press}/ompCollectionManager/proposals` lists proposals;
press managers accept or decline them, volume editors see their own volumes.
`/{press}/ompCollectionManager/volume/{bookId}` is the chapters board: one card
per chapter in five columns, links into each chapter submission's core
workflow, invitations and the roll-up (volume editors; press managers can only
look).
Chapter review itself (internal and external review, reviewers, decisions,
discussions) happens in core, inside the chapter submission. Chapter
submissions are kept out of the press-wide editorial dashboard lists; volume
editors find them under "Assigned to me", and authors and
reviewers still see their own.

**Author page** (`pages/ChapterHandler.php`): `/{press}/ompCollectionManager/chapter/{key}`.
The link always resolves; the first visit creates the account. The page shows
a progress stepper, the current task, the upload form (first version, then
revisions into the open review round), reviews the editors have shared, the
chapter's files and the decline / withdraw actions.

**Email safety**: plugin mail goes through `classes/Mailer.php`
(`sendEditorApproved()` or `sendAutomaticReminder()`, one recipient at a time,
logged, press-wide suppression). Core mail about a chapter submission passes
`ChapterEmailPolicy`, which applies the same suppression, removes Cc and Bcc
from mail to a chapter author and logs every recipient with book and chapter.
The plugin never calls `Repo::submission()->submit()`, so core sends no
automatic acknowledgement to chapter authors.

**Open work**: proposal submission wizard section, reminder task, editor
settings, notifications for editors when a chapter arrives.
