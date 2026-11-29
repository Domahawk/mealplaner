# Mealplaner

Mealplaner will manage nutritional food products, recipes, and daily calorie and
macronutrient intake. Its first milestone is **MVP v0.1.0**.

The repository currently contains an integrated Laravel + Vue 3 PWA starter, not the
completed Mealplaner product. It is **one root Laravel application**, with Vue and
TypeScript under `resources/js`, a Blade HTML entry, and Laravel's Vite plugin.
The browser uses same-origin REST endpoints. Production is one application deployment;
Node/Vite provide development assets and build the frontend bundle.

[![Project Foundation CI](https://github.com/Domahawk/mealplaner/actions/workflows/ci.yml/badge.svg)](https://github.com/Domahawk/mealplaner/actions/workflows/ci.yml)

**CI status:** [Project Foundation CI](.github/workflows/ci.yml) passed on GitHub for
main commit `8069f92`; [verified run](https://github.com/Domahawk/mealplaner/actions/runs/41769545670). It runs on pushes, pull requests, and
manual dispatch. See [CI status and troubleshooting](docs/ci.md) and the
[verification record](docs/VERIFICATION.md) for scope and results.

## Current capabilities and MVP scope

The integrated frontend now displays the Mealplaner header, Home welcome message,
About page, and Not Found page using the existing responsive styling. Route-specific
titles, a skip link, and main-content focus after navigation support keyboard use.
Existing Pinia-backed light/dark/system preferences, the user-triggered API/database
connection check, Laravel liveness, and production PWA build/update support are preserved.
No Inertia, Livewire, or authentication package is installed.

Registration, login and logout are implemented with Laravel-native sessions and
the integrated Vue forms. Session/CSRF protections, authenticated reloads and protected
account navigation are tested. See [authentication](docs/authentication.md) for routes,
validation, throttling and limitations; the [TASK-09 audit](docs/authentication-audit.md)
records the earlier baseline.

[Authorization conventions](docs/authorization.md) define server-side route protection,
session-owned identity and the scoped queries/Policies required for future resources.
Two-user tests verify existing account boundaries. Unknown `/account/...` paths
return 404. The authenticated [Product REST API](docs/product-api.md) supports owned
product CRUD, validation and pagination. The [Products interface](docs/product-ui.md)
now provides create/edit forms, deletion confirmation and pagination at `/products`.
TASK-16 adds case-insensitive name/brand search, optional nutrition ranges and
shareable URL state, with debounced requests and filtered pagination.
The [Recipe REST API](docs/recipe-api.md) now provides owned CRUD, transactional
ingredients and calculated total/per-serving nutrition. The [Recipes interface](docs/recipe-ui.md)
provides authenticated recipe CRUD, ingredient editing and live nutritional previews at
`/recipes`. Food logs have no endpoints yet.

[TASK-12 security verification](docs/security-verification.md) covers the current
account flows, session invalidation/concurrency, CSRF, throttling and client-state
handling. It records resolved defects and the limits of local MVP verification.

Planned MVP capabilities, **not yet implemented**:

1. Record consumption by date.
2. View daily calorie and macronutrient totals.

The User, Product and Recipe models, migrations, native factories and ownership
Policies exist. TASK-18 adds recipe/ingredient persistence and safe product-reference
deletion. TASK-19 adds recipe HTTP CRUD and exact nutrition calculation; TASK-20 adds its Vue
management interface. Food intake remains future work.
The [product data model](docs/products.md) stores exact per-100-g nutrition and optional
package information. Read-only TASK-19 inspection confirms all existing migrations,
including recipes and ingredients, are applied in development. TASK-19 ran no
development migrations or existing-data writes. PostgreSQL connectivity, migration
compatibility and reconnect persistence are verified in isolated testing databases.
Local cache and sessions use files. See [database.md](docs/database.md) for safe
migration procedures and [VERIFICATION.md](docs/VERIFICATION.md) for historical results.
Food-log schema and daily intake workflows remain future work.

## Detected stack

Versions verified in the existing running containers on 2026-11-02:

| Area                                    | Detected version         |
| --------------------------------------- | ------------------------ |
| PHP / Laravel                           | 8.5.12 / 13.39.0         |
| Composer                                | 2.10.3                   |
| Vue / Vue Router / Pinia                | 3.5.44 / 4.6.4 / 3.0.4   |
| TypeScript / Vite / Laravel Vite plugin | 5.8.3 / 7.3.7 / 2.1.0    |
| Node.js / npm                           | 24.22.2 / 11.19.1        |
| PostgreSQL / Nginx                      | 18.6 / 1.30.6            |
| PHPUnit / Pint                          | 12.5.43 / 1.32.1         |
| PHPStan / Larastan                      | 2.3.4 / 3.13.2           |
| Vitest / Vue Test Utils                 | 4.1.12 / 2.5.1           |
| ESLint / Prettier / Vue TSC             | 9.39.5 / 3.9.10 / 3.3.14 |
| Playwright / vite-plugin-pwa            | 1.64.1 / 2.0.0           |

Both `composer.lock` and `package-lock.json` are present. Installed Composer packages
and direct npm packages match the lockfiles. Do not reinstall or scaffold the application
to work around missing host tools. The root PHP requirement is `^8.5`; host PHP 8.4.1
is incompatible. Host dependency mount directories do not expose the container volumes'
installed packages. Use the existing container workflow.

## Repository structure

```text
app/                       Laravel controllers, Form Requests, User/Product/Recipe models and Policies
bootstrap/                 Laravel startup and route registration
config/                    Laravel configuration
database/                  Cache/users/products/recipes/ingredient migrations and factories; empty seeder
resources/js/              Integrated Vue SPA: views, components, router, stores,
                           composables, and same-origin API helper
resources/css/app.css      Responsive application and theme styling
resources/views/app.blade.php  Laravel-served HTML entry using @vite
routes/{web,api,console}.php   HTTP, API, and console routes
public/                    Web root, icons, generated public/build assets
tests/{Feature,Unit,Postgres}/  PHPUnit suites; generated PostgreSQL database, optional SQLite
tests/{frontend,e2e}/       Vitest and Playwright tests
docker/{php,node,nginx}/    Existing local runtime configuration
compose.yaml               PostgreSQL, PHP, Vite, and Nginx services
scripts/                   Key initialization and verification helpers
docs/                      Architecture, development, deployment, verification
AGENTS.md                  Mandatory instructions for future Codex work
```

There are no separate backend/frontend application directories. Compose's `backend`
and `frontend` service names identify PHP and Vite processes for this same application.

## Integrated frontend

Laravel serves `resources/views/app.blade.php`, whose `@vite` directive loads
`resources/js/app.ts`. That entry imports `resources/css/app.css`, registers the
existing Pinia instance and Vue Router, and mounts `App.vue` into `#app`.
There is one root package manifest, lockfile, Vite configuration, and deployment.

HTML5-history routes include `/` (`welcome` route name), `/about`, `/login`,
`/register`, protected `/account`, `/products` and `/recipes`, and the Not Found catch-all, with page-specific
titles. Laravel continues handling API, health, storage, and worker namespaces
separately. Pinia stores manage theme, connectivity and session-backed account state.
The authentication guard restores server-owned identity before private navigation;
Laravel independently protects the account entry and current-user endpoint.

TypeScript remains strict, with Vue TSC checking application components, tests, and
tool configuration. Vitest and Vue Test Utils live under `tests/frontend`; Playwright
checks live under `tests/e2e`. `npm run test:unit` now aliases the existing `npm run test`
command, preserving both names.

Requests continue using relative `/api/ready`; no `VITE_API_BASE_URL` or new API client
is needed. Existing public `VITE_APP_NAME` and `VITE_PWA_SHORT_NAME` control build-time
PWA/offline metadata. The product header and route titles display Mealplaner. Local
metadata overrides are preserved; no actual environment file was overwritten.
All `VITE_*` values are public: never put credentials or private tokens there.

See [DEVELOPMENT.md](docs/DEVELOPMENT.md) for commands, HMR configuration, production
builds, and frontend testing conventions.

## Local setup and development

The existing setup uses Docker Engine with Compose v2, Git, and default loopback
ports 8000 and 5173. No host PHP, Composer, Node/npm, or PostgreSQL installation is required. Runtime
images are pinned to compatible versions and immutable digests. Fedora bind mounts
use shared SELinux labels and generated files use the configured host UID/GID.
For a checkout that has no local environment file, create it once:

```bash
test -f .env || cp .env.example .env
```

Supply local database credentials privately in the ignored environment. Preserve any
existing environment and application key. Keep the example's file-session/file-cache
and synchronous-queue settings until persistence requirements are deliberately changed.
Set `LOCAL_UID`/`LOCAL_GID` to `id -u` / `id -g` before building for host ownership. `APP_NAME` remains configurable;
existing local overrides are preserved rather than overwritten. The current public
name override is `MealPlaner`, while the example/default spelling is `Mealplaner`.
Logging uses the existing stack/single-file channel under `storage/logs/laravel.log`;
never log credentials or request secrets. Never print environment contents,
keys, or resolved configuration containing credentials.

Normal development startup, when needed:

```bash
docker compose up -d --build
docker compose ps
```

The existing entrypoints install locked dependencies into named volumes when needed
and initialize only an empty application key. They never run migrations. Startup fails if a tracked lockfile or the prepared `.env` is missing.
The full [fresh-clone workflow](docs/DEVELOPMENT.md#docker-setup-from-a-fresh-clone)
covers readiness, private configuration, dependency installation, conditional key
initialization, database inspection, safe migration decisions, and testing.
For readiness waiting, add `--wait --wait-timeout 300` to `up`.

| Default URL                        | Purpose                                                                                                       |
| ---------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `http://localhost:8000`            | Application entry: Laravel serves the Vue SPA.                                                                |
| `http://localhost:5173`            | Vite development modules/HMR, not a standalone application.                                                   |
| `http://localhost:8000/up`         | Laravel liveness.                                                                                             |
| `http://localhost:8000/api/health` | Public, database-independent API liveness: HTTP 200 with `{"status":"ok"}`.                                   |
| `http://localhost:8000/api/ready`  | Existing database-backed readiness: HTTP 200 with `{"status":"ok","database":"connected"}`, or safe JSON 503. |

Vue Router handles `/`, `/about`, and unknown client routes without full reloads.
Laravel excludes API/framework/static namespaces from its SPA fallback. The existing
local filesystem also registers signed GET/PUT `/storage/{path}` routes.

## Code quality

Run the standardized, non-mutating quality gates from the repository root using the
existing containers and mapped users:

```bash
docker compose exec -T --user app backend composer quality
docker compose exec -T --user node frontend npm run quality
```

Both commands fail with a nonzero exit status if any included check fails. They do
not reformat or fix source files; tools may update ignored caches. No host PHP,
Composer, or Node installation is required. Use the existing lockfiles and dev
packages; no additional application or quality-tool installation is needed.

| Capability                      | PHP: `composer <script>`                     | Frontend: `npm run <script>`                                 |
| ------------------------------- | -------------------------------------------- | ------------------------------------------------------------ |
| All quality checks              | `quality`: Pint check, then PHPStan/Larastan | `quality`: ESLint, Prettier check, then Vue TSC              |
| Formatting check                | `format:check`: Pint Laravel preset          | `format:check`: Prettier                                     |
| Lint                            | `lint`: compatible alias for `format:check`  | `lint`: ESLint, including Vue/TypeScript; warnings also fail |
| Static analysis                 | `analyse`: PHPStan level 8 with Larastan     | `type-check`: strict TypeScript/Vue TSC                      |
| Apply formatting (writes files) | `format`: Pint                               | `format`: Prettier                                           |
| Apply lint fixes (writes files) | Use Pint's `format` for PHP style            | `lint:fix`: ESLint fixes; remaining warnings/errors fail     |

PHPStan covers `app`, the two maintained bootstrap files, `config`, `database`,
`routes`, and PHP `scripts`; it does not execute migrations or database verification
scripts. Pint checks maintained PHP source with its Laravel preset. ESLint checks
JavaScript, TypeScript, and Vue using the existing recommended flat configurations;
Prettier handles supported frontend/configuration/documentation files, with PHP and
Blade left to their existing conventions. Generated output, dependencies, runtime
storage, and test coverage are excluded from frontend checks. Vue TSC retains strict
checking, unchecked-index and exact-optional-property checks, and unused-symbol checks
for application code, Vue components, TypeScript tests, and tool configuration.

Formatting/lint-fix commands intentionally modify files: review their scope and the
diff, then rerun both quality gates. Never add broad suppressions or generated ignore
baselines just to pass a check. This task adds no CI workflow or Git hook.

Tests and production builds remain separate checks:

```bash
docker compose exec -T --user app backend composer test
docker compose exec -T --user node frontend npm run test:unit
docker compose exec -T --user node frontend npm run build
docker compose exec -T --user node frontend npm run verify:build
```

The canonical backend command provisions a fresh guarded PostgreSQL test database
and restricted login. It never migrates or resets the development database; the
optional `composer test:sqlite` retains memory-only checks. Build still includes mandatory
Vue TSC checking. See [VERIFICATION.md](docs/VERIFICATION.md) for executed results and
[DEVELOPMENT.md](docs/DEVELOPMENT.md) for container setup and optional integration tests.

## Automated testing

The full backend suite now runs on an isolated PostgreSQL database, using the existing
PHPUnit setup. Vitest and Vue Test Utils test the integrated Vue components/application.
Run unattended commands through the existing containers:

```bash
docker compose exec -T --user app backend composer test
docker compose exec -T --user node frontend npm run test:unit
docker compose exec -T --user app backend composer test:coverage
docker compose exec -T --user node frontend npm run test:coverage
```

Build the frontend first with `npm run build` so the backend production-asset smoke
test executes rather than reporting a skip. After updating this checkout, rebuild the
PHP image for Xdebug and install changed locked npm dependencies through Docker;
see [testing.md](docs/testing.md#setup-and-commands). No host language runtime is needed.

Each canonical backend run creates a random database/login, boots guarded testing
configuration, verifies the actual database identity/permissions before Laravel's
transaction traits, applies ordinary migrations only to that new database, and removes
only its own resources afterward. Database-writing tests use `DatabaseTransactions`;
no database resets are used. `composer test:sqlite` remains available for fast isolated
memory checks. Never run the PostgreSQL XML manually with development credentials.

Coverage uses development-only Xdebug **3.5.3** (off unless requested) and the matching
Vitest V8 provider **4.1.12**. PHP HTML/Clover reports appear under `coverage/php/`;
frontend HTML/LCOV/summary reports under `coverage/frontend/`. JUnit files are written
to `test-results/backend.xml`, `test-results/backend-sqlite.xml`, and
`test-results/frontend.xml`. These generated artifacts are ignored by Git.

The [testing guide](docs/testing.md) documents isolation, migrations, transaction
conventions, report paths, and the serial GitHub Actions command sequence. Current
results and coverage measurements are in [VERIFICATION.md](docs/VERIFICATION.md).
The [CI workflow](.github/workflows/ci.yml) reuses these checks; no deployment or
unrelated application feature is introduced.

## Verification commands and current results

TASK-19 passes **442 PostgreSQL tests / 8,370 assertions**, **378 optional SQLite
tests / 4,480 assertions**, **63 frontend tests**, both quality gates and production
build/artifact checks. PHP statement coverage is **99.43%** (348/350). Real HTTP checks
in an isolated runtime verify Recipe CRUD, cookies/CSRF, ownership, ingredient
replacement, live Product nutrition recalculation and deletion integrity. No
frontend changes, dependencies or development-data writes were required. See the
[Recipe API contract](docs/recipe-api.md) and [verification record](docs/VERIFICATION.md).

TASK-18 passes **367 PostgreSQL tests / 6,803 assertions**, **303 optional SQLite
tests / 3,457 assertions**, **63 frontend tests**, both quality gates and production
build/artifact checks. Recipes and ingredients now have validated relationships,
same-owner model/database constraints and safe cascade/restrict behavior. Referenced
Product deletion returns 409 with a clear dialog message. At TASK-18 verification,
both new migrations were pending in development; no development records were changed. See the
[recipe data model](docs/recipes.md) and [verification record](docs/VERIFICATION.md).

TASK-16 passes **62 frontend tests**, **303 PostgreSQL tests / 5,773 assertions**,
**265 optional SQLite tests / 3,142 assertions**, both quality gates and production
build/artifact checks. Frontend line coverage is **94.64%**. Chrome verified combined
search/ranges, filtered pagination, bookmark/history restoration, field errors,
owner isolation, CRUD preservation and mobile/desktop light/dark layouts. Read-only
status now shows the existing products migration applied; TASK-16 ran no development
migration. See the [API contract](docs/product-api.md), [UI guide](docs/product-ui.md)
and [verification record](docs/VERIFICATION.md).

TASK-15 passes **50 frontend tests**, **224 PostgreSQL tests / 4,267 assertions**,
both quality gates and production build/artifact checks. Frontend line coverage is
**93.60%**. Chrome verified real registration/session/XSRF, product CRUD and pagination,
private route reload/logout protection and responsive light/dark layouts using an
isolated testing database. See [Product UI](docs/product-ui.md) and the
[verification record](docs/VERIFICATION.md). The development products migration
was pending at TASK-15; TASK-16 now records it applied without running migrations.

TASK-14 passes **223 PostgreSQL tests / 4,244 assertions**, **185 optional SQLite
tests / 2,253 assertions**, **32 frontend tests**, both quality gates and production
build/artifact checks. PHP app/routes coverage is **99.40% (165/166 statements)**.
Authenticated CRUD, owner boundaries, precise validation, pagination and real
login-cookie/CSRF/logout integration are verified in isolated testing databases.
The development products migration was pending at TASK-14; see current [Product API setup](docs/product-api.md).

TASK-13 passes **126 PostgreSQL tests / 2,100 assertions**, **88 SQLite tests /
885 assertions**, **32 frontend tests**, both quality gates and production build
checks. PHP coverage is **99.02% (101/102 statements)**. The product migration remains
pending in development; all product persistence tests used isolated databases.
See the [verification record](docs/VERIFICATION.md).

TASK-12 passes **88 PostgreSQL tests / 1,481 assertions**, **83 SQLite tests**,
**32 frontend tests**, both quality gates, coverage and production build checks.
Isolated Chrome/HTTP probes verify account flows, shared-file throttling and delayed
read/logout ordering, including a negative control that reproduces the fixed race.
Production dependency audits report no advisories; 26 existing low/moderate development
findings remain. See [security verification](docs/security-verification.md).

TASK-11 verifies current authorization boundaries: **70 PostgreSQL tests / 1,105
assertions**, **65 optional SQLite tests**, **26 frontend tests**, quality gates,
coverage and production build validation. Tests cover guest denial, two-user account
isolation, forged identifiers and stale browser state. Domain ownership tests will
be added with their actual features. See the [current verification record](docs/VERIFICATION.md#task-11--authorization-2026-11-04).

TASK-10 passes **58 PostgreSQL backend tests / 879 assertions**, **53 optional
SQLite tests**, **23 frontend tests**, both quality gates, coverage and production
build validation. Chrome verified the complete account flow and authenticated reloads
on an isolated PostgreSQL database. Development assets and public routing passed;
production PWA checks also passed, including offline account-route denial.
The records below describe earlier foundation tasks; current details are in
[VERIFICATION.md](docs/VERIFICATION.md#task-10--complete-authentication-2026-11-04).

Run existing tools from the root application through running containers:

```bash
docker compose exec -T --user app backend php artisan --version
docker compose exec -T --user app backend php artisan route:list -v
docker compose exec -T --user app backend composer validate --strict
docker compose exec -T --user app backend composer check-platform-reqs
docker compose exec -T --user app backend composer test
docker compose exec -T --user app backend composer quality
docker compose exec -T --user node frontend npm run quality
docker compose exec -T --user node frontend npm run test:unit
docker compose exec -T --user node frontend npm run build
docker compose exec -T --user node frontend npm run verify:build
```

TASK-03 verification passes: lockfile installation with `npm ci`, **10 frontend
tests**, strict type checking, ESLint, Prettier, production build/artifact verification,
and **3 development browser tests**, including real Vue/CSS HMR without reloading.
One production-offline browser test was skipped in development mode. Chrome also
verified keyboard navigation, titles, direct-route refresh, theme switching, and
responsive layouts at 1440, 768, 390, and 320 pixels. All **15 backend tests / 76
assertions** and Pint still pass; API health/readiness and Laravel routes remain intact.
See [VERIFICATION.md](docs/VERIFICATION.md) for results and remaining dependency advisories.

TASK-04 adds **24 default tests / 98 assertions** and **3 PostgreSQL tests / 49
assertions**, all passing. Default tests use guarded SQLite memory storage; the
PostgreSQL runner provisions a fresh database and restricted login, verifies existing
migrations and commit/reconnect persistence, and removes only those test resources.
It no longer recreates PostgreSQL. `pdo_pgsql` is required and available.

TASK-04 preserved the development database and local environment. During TASK-05,
an initial verification probe mistakenly created two empty cache tables. Both were
removed on 2026-11-04 after explicit approval, locks, and empty-table checks, restoring
the original zero-table state. No existing records were changed or deleted. See the
[incident record](docs/VERIFICATION.md#verification-incident-and-approved-cleanup)
before development schema work. TASK-10 subsequently initialized only users and
migration history after confirming the local database was empty. `.env.example` uses nonsecret Mealplaner database
placeholders with a blank password. Keep `DB_HOST=postgres` inside the existing Compose
network; use `127.0.0.1` only for an appropriate host-reachable database. The current
container does not publish a database port. See [database.md](docs/database.md) for
variables, permissions, safe migrations, isolation, and persistence limits.

`/api/ready` remains the database probe; `/api/health` is database-independent.
TASK-05 also passes **25 backend tests / 101 assertions**, all existing PHP/frontend
quality checks, the production build, and **3 development browser checks**. It verifies Docker startup and restart/recreation persistence using an isolated
restricted-role test database on the existing volume. See the verification record for
the initial probe issue and cleanup status. Development browser/HMR checks are rerun; production offline/update/device installation remains
separate verification work.

`npm run dev` starts Vite; `npm run format` modifies files and should be used only
within the intended change scope. `npm run test:e2e` requires deliberate browser/runtime
setup, and its HMR test temporarily edits source. Do not remove database volumes.

## Documentation and next steps

- [AGENTS.md](AGENTS.md): permanent architecture, coding, verification, and safety rules.
- [Architecture](docs/architecture.md): integration, routing, ownership direction,
  infrastructure, detected versions, decisions, and technical debt.
- [Authentication audit](docs/authentication-audit.md): existing security primitives,
  test coverage, missing account flows and subsequent implementation requirements.
- [Authentication](docs/authentication.md): current registration/login/logout flows,
  session/CSRF handling, validation, throttling, setup and test conventions.
- [Authorization](docs/authorization.md): current route audit, account access tests,
  IDOR prevention and required Policies/scoped queries for future owned resources.
- [Security verification](docs/security-verification.md): authentication coverage,
  resolved security/functionality defects, dependency audits and remaining limitations.
- [CI guide](docs/ci.md): workflow triggers, isolation, runtimes, caching, reports,
  local reproduction, hosted-status limits, and troubleshooting.
- [Testing guide](docs/testing.md): canonical PostgreSQL tests, safe Laravel utilities,
  component tests, coverage, JUnit artifacts, and unattended CI commands.
- [Verification record](docs/VERIFICATION.md): current stabilization results and the
  historical architecture-audit baseline.
- [Product UI](docs/product-ui.md): authenticated product management, form feedback,
  confirmation, pagination, request/session handling and local prerequisites.
- [Product API](docs/product-api.md): session-authenticated CRUD endpoints, JSON shapes,
  precision validation, pagination and ownership enforcement.
- [Recipe API](docs/recipe-api.md): endpoints, ingredient replacement, authorization,
  atomic writes and exact total/per-serving nutrition calculations.
- [Recipe data model](docs/recipes.md): ingredient quantities, same-owner constraints,
  relationships, factories, safe deletion and TASK-19 HTTP boundaries.
- [Product data model](docs/products.md): per-100-g units, exact decimals, constraints,
  ownership, factories and future reference boundaries.
- [Database guide](docs/database.md): PostgreSQL requirements, safe migration workflow,
  restricted integration testing, and persistence verification bounds.
- [Development guide](docs/DEVELOPMENT.md): Docker-only fresh setup, pinned runtimes,
  commands, HMR, safe persistence, backup, Fedora/SELinux, and troubleshooting.
- [Laravel Cloud guide](docs/LARAVEL_CLOUD.md): future single-application deployment
  reference, not an executed deployment. Review provider and secret-handling steps
  against AGENTS.md before any deployment task.
- [Template reuse guide](docs/NEW_PROJECT.md): reference for creating a different
  project from the starter; do not use it to scaffold another application here.

Next steps are domain features and their ownership checks within this integrated application,
plus deliberate dependency/security maintenance. The locked dependency audit reports
26 low/moderate development-graph findings; the production-only audit reports zero.
No forced upgrades, database schema changes, CI workflows, cloud deployments, or
application restructuring were introduced by frontend integration.
