# Local test environment

A single Podman/Docker container with Apache, PHP 8.2, MariaDB and OMP 3.6.0,
installed with a test press. The plugin is bind-mounted from this repository, so
edits are live without rebuilding.

Use it for local development only: fixed passwords, mail is written to the
container log instead of being sent, and the server listens on 127.0.0.1 only.

OMP 3.6 has no release tarball yet, so the image clones the `main` branch of
[`pkp/omp`](https://github.com/pkp/omp) with its submodules, installs Composer
and npm dependencies and builds the Vite bundles. The first `build` therefore
takes several minutes; later builds reuse the cached layers.

## Usage

```sh
dev/omp-dev.sh up      # build the image if needed and start the container
dev/omp-dev.sh logs    # follow Apache, PHP and mail output
dev/omp-dev.sh shell   # bash inside the container, in /var/www/html
dev/omp-dev.sh down    # stop and remove the container
dev/omp-dev.sh reset   # down, then up (fresh database on the next start)
dev/omp-dev.sh build   # rebuild the image after editing dev/Containerfile
dev/omp-dev.sh fixtures # load demo data: chapters in every lifecycle stage
dev/omp-dev.sh test    # run the unit tests (tests/Unit) in a throwaway container
```

CI (`.github/workflows/tests.yml`) builds the same image and runs
`dev/omp-dev.sh test` on every pull request and push to `main`. `main` is
protected: changes go through a pull request, and it can only be merged once
the "Unit tests (container)" check has passed.

To run a second press next to the first, for example from a git worktree,
give it its own name and port: `OMP_CONTAINER=omp-cm-wt OMP_PORT=8081 dev/omp-dev.sh up`
(and the same variables for every other command).

Open <http://localhost:8080/index.php/test> (set `OMP_PORT` to change the port).

Load the demo data with `dev/omp-dev.sh fixtures` (see [Lifecycle fixture](#lifecycle-fixture)),
then sign in at <http://localhost:8080/index.php/test/login>. All demo accounts
use the password `ompfixture`:

| Try it as … | Username | Where to go after signing in |
| --- | --- | --- |
| Volume editor | `fxvoled` | Dashboard menu **Edited volumes**, then *Rivers, Rights and Rules* (its chapters board). Open a chapter from its card to review it and decide on it. |
| Chapter author reading the volume page | `fxch05` | Chapter 5's one-click link, then **About this volume**. |
| Chapter author, still writing | `fxch05` | Chapter 5's one-click link. Uploading a file sends the chapter to the volume editor. |
| Chapter author, asked for revisions | `fxch10` | Chapter 10's one-click link: shared reviews and the upload for the revised version. |
| New chapter author without an account | — | The one-click link of chapter 1 or 2, in a private browser window. |
| Press manager | `admin` (password `ompadmin`) | Dashboard menu **Edited volumes**, then **Proposals**. |

The one-click links are printed by `dev/omp-dev.sh fixtures`. The other fixture
accounts (`fxch01`–`fxch13`, `fxreviewer2`) are listed per chapter in the
[Lifecycle fixture](#lifecycle-fixture) table below.

The base accounts created on the first start, `editor` (`ompeditor`, series
editor) and `reviewer` (`ompreviewer`), are reused by the fixture; `author`
(`ompauthor`) and `chapterauthor` (`ompchapter`) also still exist but no
fixture data belongs to them.

The first start installs the OMP schema, creates the test press and enables the
plugin. If you need the extra accounts later:

```sh
podman exec -it omp-collectionmanager bash -lc 'php tools/devSetup.php users'
```

## Lifecycle fixture

`fixtures` fills the test press with demo data so every stage of the pipeline
can be looked at without clicking through it:

```sh
dev/omp-dev.sh fixtures          # load once
dev/omp-dev.sh fixtures --reset  # delete the previous fixture data and reload
```

It creates five edited volumes (all dates are relative to the day you load it):

| Volume | Phase | What it shows |
| --- | --- | --- |
| Courts and Climate | `proposal` | Proposal submitted, no review yet |
| Property After Ownership | `review` | Proposal review with two book-level reviewers and a sample chapter |
| Transitional Justice and the Environment | `decision` | Both proposal reviews in, decision pending |
| Rivers, Rights and Rules | `collection` | Thirteen chapters, one per lifecycle stage (below) |
| Watching the Watchers | `complete` | Both chapters accepted and copied into the book (roll-up done) |

Chapters of *Rivers, Rights and Rules* (board: `/test/en/ompCollectionManager/volume/{bookId}`,
or "Chapters board" on the proposals page). Chapters 7–12 have a hidden chapter
submission; its review round is the one core shows in the chapter's own workflow.

| # | Stage | Board column | Contribution | Review (chapter submission) | Sign in as |
| --- | --- | --- | --- | --- | --- |
| 1 | Invited, link not opened | Invitation | `invited` | — | one-click link (printed) |
| 2 | Link opened, no account yet | Invitation | `opened` | — | one-click link (printed) |
| 3 | Account created, not started | Invitation | `committed` | — | `fxch03` |
| 4 | Invitation declined | Closed | `declined` | — | — |
| 5 | Writing, deadline in 6 days, reminder sent | Writing | `writing` | — | `fxch05` |
| 6 | Overdue by 12 days, two overdue reminders | Writing | `writing` | — | `fxch06` |
| 7 | First version uploaded, waiting for the editors | Review | `delivered` | submission stage | `fxch07` |
| 8 | Internal review by the volume editors | Review | `delivered` | internal round 1, pending reviews | `fxch08` |
| 9 | External review, one of two reviews in | Review | `delivered` | external round 1, reviews ready | `fxch09` |
| 10 | Revisions requested after round 1 | Writing | `delivered` | revisions requested | `fxch10` |
| 11 | Revision uploaded, decision due | Review | `delivered` | revisions submitted | `fxch11` |
| 12 | Accepted | Accepted | `delivered` | accepted, in copyediting | `fxch12` |
| 13 | Withdrawn by the author after committing | Closed | `withdrawn` | — | `fxch13` |

All fixture accounts (`fxvoled`, `fxch01`–`fxch13`, `fxreviewer2`) use the
password `ompfixture`; the existing `editor`, `reviewer` and `admin` accounts
are reused. `fxvoled` (Valeria Volume-Editor) submitted every fixture book, is
its Editor contributor and therefore the volume editor of every chapter
submission: sign in as `fxvoled` to work on the board and take chapter
decisions. `editor` is the series editor of the books only, and `reviewer` has
review assignments in chapters 8, 9 and the proposal reviews. The command
prints the same table with every chapter's one-click link (authors with an
account sign in, then open it).

The fixture runs the plugin's own code where it exists (`ProposalWorkflow::accept()`,
`ChapterMaterializer`, `ChapterSubmissionSpawner` for every first upload and
`ChapterRollUp` for the completed volume). What core only does through HTTP
requests (review rounds, review files, reviewer assignments, editorial decisions)
and the plugin's reminder and email log rows are written straight to the
database. The IDs of the book submissions are kept in the plugin setting
`fixtureSubmissionIds`; `--reset` deletes them together with their chapter
submissions (found through `ocm_chapter_submissions`).

## Email

Emails are written to the container log instead of being sent, including the
one-click links the plugin generates:

```sh
dev/omp-dev.sh logs
```

## Scheduled tasks

Reminders are sent by a scheduled task. Run one manually as `www-data` — running
it as root leaves the cache owned by root and breaks the web server:

```sh
dev/omp-dev.sh shell
runuser -u www-data -- php lib/pkp/tools/scheduler.php test \
  --name="PKP\task\ReviewReminder"
```

Replace the class name once the plugin registers its own reminder task.

If the cache is already owned by root: `chown -R www-data:www-data cache`.

## Podman on macOS

The Podman machine must share `/Users`, `/private` and `/var/folders`, otherwise
the bind mount of this repository is empty inside the container:

```sh
podman machine stop
podman machine set --rootful=false --now \
  --volume /Users --volume /private --volume /var/folders
```

## Files

| File | Purpose |
| --- | --- |
| `Containerfile` | Image: PHP 8.2 + Apache, MariaDB, OMP 3.6, PHPUnit |
| `build-install.sh` | Build-time: create the database, install OMP, create the press |
| `entrypoint.sh` | Container start: fix config, enable the plugin, create users |
| `devSetup.php` | Install/press/user/fixture setup; copied into `tools/` at runtime |
| `LifecycleFixture.php` | Demo proposals and chapters in every lifecycle stage (`fixtures`) |
| `omp-dev.sh` | Container management (build/up/down/reset/logs/shell) |
| `package.sh` | Build a release tarball and the plugin gallery metadata |
| `gallery/` | Plugin gallery description and metadata template |

## Releases

The release package contains only what OMP needs at runtime; `dev/`, tests and
CI configuration are excluded via `.gitattributes`.

1. Set `<release>` and `<date>` in `version.xml`.
2. Run `dev/package.sh` — it writes the tarball, its `.md5`, and
   `gallery-release.xml` / `gallery-plugin.xml` to `dist/`.
3. Tag the release (`git tag -a v0.1.0 -m "0.1.0"`). The tag must match the
   version in `version.xml`.
4. Create the GitHub release and attach the tarball and `.md5`.
5. Submit `gallery-release.xml` to the PKP plugin gallery (first release only:
   also `gallery-plugin.xml`).

### Updating a server from a release

```sh
cd /path/to/omp/plugins/generic
curl -LO https://github.com/cboulanger/omp-collection-manager/releases/download/v0.1.0/ompCollectionManager-v0.1.0.tar.gz
curl -LO https://github.com/cboulanger/omp-collection-manager/releases/download/v0.1.0/ompCollectionManager-v0.1.0.tar.gz.md5
md5sum -c ompCollectionManager-v0.1.0.tar.gz.md5
mv ompCollectionManager ompCollectionManager.bak
tar xzf ompCollectionManager-v0.1.0.tar.gz
php /path/to/omp/lib/pkp/tools/installPluginVersion.php \
  /path/to/omp/plugins/generic/ompCollectionManager/version.xml
```

Then reload PHP-FPM (or restart Apache).
