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

## Development

`dev/` contains a self-contained Podman/Docker environment (Apache, PHP 8.2,
MariaDB, OMP 3.6, a test press) with the plugin mounted live. See
[dev/README.md](dev/README.md).

## License

GNU GPL v3. See [LICENSE](LICENSE).

## Implementation status

The pipeline is built bottom-up; the parts below run in the development
environment (`dev/README.md`).

**Data model** (`OcmSchemaMigration`, `SCHEMA_VERSION = 2`): `ocm_proposals`,
`ocm_proposed_chapters`, `ocm_chapter_users`, `ocm_chapter_state` (the
contribution track: invited, opened, committed, writing, delivered, declined,
withdrawn), `ocm_chapter_submissions` (chapter → hidden chapter submission) and
`ocm_email_log`. Version 2 replaces the chapter-scoped review rounds of
version 1; see issue #3.

**Domain** (`classes/`): `Phase` state machine (proposal, review, decision,
declined, collection, complete), `ProposalWorkflow` (accept / decline),
`ChapterMaterializer`, `ChapterSubmissionSpawner` (first upload creates an
ordinary OMP submission for the chapter: chapter author as author, the volume
editors as full editors), `VolumeEditors` (see below), `ChapterReviewStatus` (reads the chapter submission's
core review round), `VolumeOverview` / `ChapterRow` (both tracks combined) and
`ChapterRollUp` (copies the newest manuscript of every accepted chapter into
the book once all chapters are accepted or closed).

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

**Editor pages**: `/{press}/ompCollectionManager/proposals` lists proposals;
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
