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
[issue #1](https://github.com/cboulanger/omp-collection-manager/issues/1).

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

**Data model** (`OcmSchemaMigration`, `SCHEMA_VERSION = 1`): `ocm_proposals`,
`ocm_proposed_chapters`, `ocm_chapter_users`, `ocm_chapter_state`,
`ocm_email_log`, `ocm_chapter_review_rounds` and a nullable
`review_assignments.chapter_id` that leaves book-level review untouched.

**Domain** (`classes/`): `Phase` state machine, `Proposal`, `ProposedChapter`,
`ChapterState`, `ChapterUser`, the matching repositories, `ChapterMaterializer`
(turns proposed chapters into `submission_chapters` + `submission_chapter_authors`,
links existing accounts silently by email, is idempotent) and
`ProposalWorkflow::accept()` (decision + materialization + one link per author).

**Editor page** (`pages/ProposalHandler.php`, press managers only):
`/{press}/ompCollectionManager/proposals` lists proposals and accepts them;
accepting creates chapters and shows the one-click links; the follow-up form
sends the invitations. `/{press}/ompCollectionManager/send` builds one
`ChapterInvitation` per author and hands it to the mail gateway.

**Author page** (`pages/ChapterHandler.php`): `/{press}/ompCollectionManager/chapter/{key}`.
The link always resolves; the first visit asks for username, password and name
and creates the account, later visits redirect to login and back.

**Email safety** (`classes/Mailer.php`): every send goes through
`sendEditorApproved()` or `sendAutomaticReminder()`; anything else throws
`EditorApprovalRequiredException`. Messages are sent one recipient at a time
(never CC/BCC), every attempt is written to `ocm_email_log` (including
suppressed ones), and the press-wide `emailsSuppressed` setting stops delivery.

**Open work**: proposal submission wizard section, chapter file upload and
revision flow, chapter review assignment UI/API, reminder task, author decline and
cancellation actions, editor settings and notifications.

