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
| `devSetup.php` | Install/press/user setup; copied into `tools/` at runtime |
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
