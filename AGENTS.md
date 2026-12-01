# OMP Developer Guide

This Open Monograph Press (OMP) repository is version 3.6.0 of the PKP scholarly press management system.

## Tech Stack

- **Backend**: PHP 8.2+ with Laravel framework components, using MySQL 5.7.22+, MariaDB 10.3+, or PostgreSQL 9.5+
- **Frontend**: Vue 3 + Vite + Tailwind CSS (via `lib/ui-library`)
- **Testing**: Cypress (E2E), Playwright (via `pkp-e2e` repo), PHPUnit (unit/integration)

## Git Structure

This is a **monorepo with git submodules**. Do not treat `lib/pkp` and `lib/ui-library` as regular directories.

| Path | Type | Description |
|------|------|-------------|
| `lib/pkp/` | Git submodule | Shared PKP Web Application Library (used by OJS, OMP, OPS, OCS) |
| `lib/ui-library/` | Git submodule | Vue component library (shared across PKP apps) |
| `plugins/*/` | Git submodules | Individual plugin repos (e.g. `makeSubmission`, `googleAnalytics`) |

**Important**: When running `composer` commands, use `-d lib/pkp` to target the PKP library subdirectory.

## Build System

The app uses **Vite to produce IIFE bundles** (for backward compatibility), not ESM.

### npm scripts

| Command | Purpose |
|---------|---------|
| `npm run dev` | Watch backend bundle + frontend bundle together |
| `npm run dev:frontend` | Watch frontend bundle only (for Reader UI changes) |
| `npm run build` | Build both backend (`build.js`) and frontend (`build_frontend.js`) |
| `npm run build:backend` | Backend bundle only |
| `npm run build:frontend` | Frontend bundle only |

### Build outputs

| Output | Location | Committed to git? |
|--------|----------|-------------------|
| Backend bundle | `js/build.js` | Yes |
| Frontend bundle | `js/build_frontend.js` | Yes |
| Styles | `styles/build.css` | Yes |
| jQuery/CSS assets | `js/build/jquery/`, `js/build/chart.js/`, etc. | Yes |

**Note**: `js/build.js` and `js/build_frontend.js` are gitignored but **committed** (see `.gitignore` lines 14–15). They are not regenerated on fresh clones.

### Entry points

- Backend: `js/load.js` → includes all PKP + OMP Vue controllers
- Frontend: `js/load_frontend.js` → Vue runtime for Reader UI

## Vue + Component Architecture

### Module alias

`@` → `lib/ui-library/src`

```js
// Example: import OMP-specific component
import Container from '@/components/Container/Container.vue';
```

### Component registration

All Vue controllers are **registered globally** on `window.pkp.controllers` via `VueRegistry`. Do not import them directly.

```js
import VueRegistry from '../lib/pkp/js/classes/VueRegistry.js';
VueRegistry.registerComponent('WorkflowPage', WorkflowPageOMP);
```

### Component locations

- Shared components: `lib/ui-library/src/components/`
- OMP-specific pages: `lib/ui-library/src/pages/`
- OMP-specific controllers: `js/controllers/`

### Storybook

Run `npm run storybook` (or `npm run storybookWithProxy`) inside `lib/ui-library` to develop components in isolation.

## Backend PHP Architecture

### Directory layout

| Path | Purpose |
|------|---------|
| `classes/` | Application classes (services, models, gateways) |
| `api/v1/` | REST API endpoints (OOMPs have their own + PKP endpoints) |
| `controllers/` | HTTP request handlers |
| `pages/` | Page controllers (route dispatchers) |
| `handlers/` | Workflow step handlers |
| `jobs/` | Queue jobs |
| `plugins/` | Plugin modules (blocks, importexport, themes, etc.) |
| `templates/` | Smarty templates |

### Library vs app

- Code under `lib/pkp/classes/`, `lib/pkp/api/`, etc. is shared across PKP apps
- Code under root `classes/`, `api/`, etc. is OMP-specific
- When in doubt, check if the same path exists in `lib/pkp/`

## Testing

### PHPUnit (unit/integration)

Use the helper script `lib/pkp/tools/runAllTests.sh`:

```bash
# Run all tests
./lib/pkp/tools/runAllTests.sh

# Run only application classes
./lib/pkp/tools/runAllTests.sh -c

# Run only library classes
./lib/pkp/tools/runAllTests.sh -C

# Run with debug output
./lib/pkp/tools/runAllTests.sh -d

# Run specific testsuites (from phpunit.xml)
./lib/pkp/tools/runAllTests.sh -c -p  # App classes + App plugins
```

**Test suites defined in `lib/pkp/tests/phpunit.xml`**:
- `LibraryJobs`, `ApplicationJobs`
- `LibraryClasses`, `ApplicationClasses`
- `LibraryPlugins`, `ApplicationPlugins`

**Environment variables required** (see `lib/pkp/tools/runAllTests.sh`):
```
BASEURL DBHOST DBNAME DBUSERNAME DBPASSWORD FILESDIR DBTYPE
```

### Cypress (E2E)

- Tests: `cypress/tests/`
  - `data/` - Application setup & content creation scenarios
  - `integration/` - Integration test suites
- Run: `npx cypress run` or `npx cypress open`

### Playwright (CI)

E2E tests live in the separate `pkp-e2e` repository. CI triggers them via workflow.

## Linting & Formatting

### JavaScript/TypeScript

- **ESLint**: Runs only on specific files (not full `./js/**`):
  ```bash
  npm run lint  # Only: js/load.js, lib/pkp/js/load.js, lib/pkp/js/usage-stats-chart.js, lib/pkp/js/classes/VueRegistry.js
  ```
- **Prettier**: Same narrow scope:
  ```bash
  npm run format  # Same files as lint
  ```

### PHP

- **Rules**: Shared rules in `lib/pkp/.php_cs_rules`, OMP-specific fixers in `lib/pkp/classes/dev/fixers/`
- **Command**:
  ```bash
  npm run php-fix
  ```
- **Excluded directories** (root & `lib/pkp`):
  - `cypress/`, `js/`, `locale/`, `node_modules/`, `styles/`, `templates/`, `vendor/`
  - Root: `cache`, `dbscripts`, `docs`, `lib`, `public`, `registry`, `schemas`
  - Git submodules (plugins, lib/pkp, lib/ui-library)

### Pre-commit hook

Runs `npm run php-fix` via `lib/pkp/tools/pre-commit.sh`, then `--dry-run` to enforce formatting.

## Configuration

### Database & app settings

1. Copy template: `cp config.TEMPLATE.inc.php config.inc.php`
2. Set `app_key` (required, used for cookie encryption)
3. Configure DB connection (`database.*` section)
4. Set `installed = On` after installation

### Setup steps

- Run `/index.php` to access the installer (if `installed = Off`)
- Or run CLI tools in `dbscripts/` for programmatic setup

## API

REST API version 1 is available at `api/v1/`. Two layers exist:

| Endpoint prefix | Source | Description |
|-----------------|--------|-------------|
| `/lib/pkp/api/v1/` | Shared PKP library | Core endpoints (users, contexts, submissions, stats, etc.) |
| `/api/v1/` | OMP-specific | Monograph-specific endpoints (e.g. `_dois`, `_submissions`, `_library`) |

## Workflow & Conventions

### Code formatting

- **PHP**: 4-space indent, PSR-12 with PKP extensions (see `lib/pkp/.php_cs_rules`)
- **JS**: 4-space indent, single quotes, no semicolons (`prettier` config)
- **Vue**: `.vue` files, single-file components

### Naming & structure

- **Classes**: `studlyCase`, matching filename
- **Methods**: `camelCase`
- **Constants**: `SCREAMING_SNAKE_CASE`
- **Database tables**: lowercase, underscored (e.g. `submissions`, `press_settings`)

### Localization

- Key extraction: `i18nExtractKeys.vite.js` (Vite plugin, extracts `.vue`, `.js`, `.tpl`)
- Locale keys stored in `locale/` subdirectories
- OMP-specific keys: `locale/*/`
- PKP shared keys: `lib/pkp/locale/*/`

## Common gotchas

| Issue | Solution |
|-------|----------|
| `npm run dev` not picking up new Vue components | Run `npm run dev` in `lib/ui-library` to sync Storybook changes |
| PHP tests failing with "could not connect to DB" | Set `BASEURL`, `DBHOST`, `DBNAME`, `DBUSERNAME`, `DBPASSWORD`, `DBTYPE` |
| Pre-commit hook fails with "files could not be formatted" | Run `npm run php-fix` manually, commit staged files again |
| Vite alias `@` not resolving | Ensure `jsconfig.json` is present; VS Code/IDE needs reload |
| JS build outputs not updating | Delete `js/build.js`, `js/build_frontend.js`, `styles/build.css` then `npm run build` |

## CI/CD

- **Main branch**: Runs on `main` and all branches (matrix: PHP 8.2/8.3, MySQL/PostgreSQL/MariaDB)
- **Schedule**: Nightly build on `main`, `stable-3_5_0`, `stable-3_4_0`, `stable-3_3_0`
- **E2E**: Triggered via `pkp-e2e` repository with `companion_branch` matching PR branch name

## Resources

- [PKP Dev Docs](https://docs.pkp.sfu.ca/dev/) — official documentation
- [PKP Community Forum](https://forum.pkp.sfu.ca/) — support & discussion
- [Issue tracker](https://github.com/pkp/pkp-lib/issues/) — bug reports & feature requests
