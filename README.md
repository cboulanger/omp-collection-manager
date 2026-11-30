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
