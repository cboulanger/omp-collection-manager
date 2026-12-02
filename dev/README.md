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
```

Open <http://localhost:8080/index.php/test> (set `OMP_PORT` to change the port).

| User | Password | Role |
| --- | --- | --- |
| `admin` | `ompadmin` | Site administrator, press manager |
| `author` | `ompauthor` | Author |
| `editor` | `ompeditor` | Series editor |
| `reviewer` | `ompreviewer` | Reviewer |
| `chapterauthor` | `ompchapter` | Author (chapter author test account) |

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
| Rivers, Rights and Rules | `collection` | Twelve chapters, one per lifecycle stage (below) |
| Watching the Watchers | `complete` | Every chapter accepted |

Chapters of *Rivers, Rights and Rules*:

| # | Stage | `ocm_chapter_state.status` | Sign in as |
| --- | --- | --- | --- |
| 1 | Invited, link not opened | `invited` | one-click link (printed) |
| 2 | Link opened, no account yet | `invited` | one-click link (printed) |
| 3 | Account created, not started | `accepted` | `fxch03` |
| 4 | Invitation declined | `declined` | — |
| 5 | Writing, deadline in 6 days, reminder sent | `in_progress` | `fxch05` |
| 6 | Overdue by 12 days, two overdue reminders | `in_progress` | `fxch06` |
| 7 | First version uploaded, no reviewers yet | `submitted` | `fxch07` |
| 8 | Under review, round 1, one of two reviews in | `submitted` | `fxch08` |
| 9 | Revisions requested after round 1 | `in_progress` | `fxch09` |
| 10 | Revision uploaded, round 2 open | `submitted` | `fxch10` |
| 11 | Accepted | `reviewed` | `fxch11` |
| 12 | Withdrawn after accepting | `cancelled` | `fxch12` |

All fixture accounts (`fxch01`–`fxch12`, `fxreviewer2`) use the password
`ompfixture`; the existing `editor`, `reviewer` and `admin` accounts are reused.
The command prints the same table with the one-click links of the chapters
whose authors have no account yet.

The fixture runs the plugin's own acceptance code (`ProposalWorkflow::accept()`
and `ChapterMaterializer`) and writes everything the plugin cannot do yet
(uploads, chapter review rounds, `review_assignments.chapter_id`, reminders,
email log) straight to the database, matching the data model in issue #1.
The IDs of the fixture submissions are kept in the plugin setting
`fixtureSubmissionIds`, which is what `--reset` deletes.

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
