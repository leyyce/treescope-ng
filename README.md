# TreeScope

**TreeScope** (`treescope-ng`) is a Citizen Science web platform for mapping trees, collecting dendrometric field measurements (height, inclination, trunk diameter, distance-measurement method, and photographic evidence), and validating crowd-sourced data through a reputation-based Quality Assurance & Governance pipeline powered by the external FastAPI microservice **[Winnow](#winnow-integration)**.

Built on the **Laravel 12 React Starter Kit** (Laravel + Inertia.js v2 + React 19 + TypeScript + shadcn/ui + Tailwind CSS v4), TreeScope runs on **FrankenPHP / Laravel Octane** with **PostgreSQL 18 + PostGIS** and **Redis**.

---

## Table of Contents

- [Key Features](#key-features)
- [Technology Stack](#technology-stack)
- [Project Structure](#project-structure)
- [Winnow Integration](#winnow-integration)
- [Local Development Setup (Docker)](#local-development-setup-docker)
- [Production Deployment (Docker)](#production-deployment-docker)
- [Common Commands Reference](#common-commands-reference)
- [Security & Safe Dependency Maintenance](#security--safe-dependency-maintenance)
- [License](#license)

---

## Key Features

- **Interactive Geospatial Tree Map:** Satellite imagery (ESRI World Imagery + CartoDB street labels) powered by Leaflet & PostGIS (`RFC 7946` GeoJSON `[lng, lat]`), with verified (green) vs. unverified (amber) markers, `All / Verified / Unverified` filter toggles, Nominatim address search, and browser geolocation.
- **Role-Aware Workspaces (`User`, `Expert`, `Admin` Panels):**
  - **User Panel:** Personal *Citizen Science Dashboard* (live trust score & tier progress, personal contributions), Citizen Tree Map (`/tree-map`), Tree/Measurement creation, and Community Review Queue (`/reviews`).
  - **Expert Panel:** System-wide *Expert Quality Assurance Dashboard* (triage table of lowest-confidence pending submissions), dedicated *QA Tree Map* (`/expert/tree-map`, defaulting to unverified trees), Review Queue, and Tree Species catalog CRUD.
  - **Admin Panel:** User management (including live `Trust Level` badges & editable `0–100` scores), Role & Permission management, and QA Tree Map access (`/tree-map?mode=qa`) with Admin Override controls.
- **Two-Layer Authorization (`Spatie RBAC` × `Winnow Reputation Governance`):**
  - Static/administrative capabilities (`validate measurement`, `override measurement`, panel & CRUD permissions) are managed in TreeScope via Spatie Laravel Permission and composable on custom roles in `/admin/roles`.
  - Dynamic per-submission review eligibility (`peer_review`, `community_review`, `expert_review`, self-review exclusion) is governed server-side by Winnow (*Pure Task Client*).
- **Automated Scoring, Multi-Voting & Audit Trail:**
  - Transactional measurement submission (`POST /api/v1/submissions`) with live species $\mu/\sigma$ plausibility statistics (`AVG` / `STDDEV_SAMP`) and graceful degradation (`unsubmitted` retry via `winnow:sync-pending`).
  - Pure-Task-Client Review Queue (`/reviews`) with `InertiaPaginator`, server-side `review_tier` filtering, and latest-wins voting (`POST /reviews/{submissionId}/votes`).
  - Inline **Review & Vote** dialogs and on-demand **Score & Audit** trail dialogs on tree detail pages (`trees/show`) showing Winnow's per-rule weighted score breakdown, thresholds, votes, and admin overrides.
  - Owner withdrawal (`PATCH /withdraw`) and Admin Override (`PATCH /override`) with strict server-side Laravel policies.
  - Idempotent, atomic webhook ingestion (`POST /api/webhooks/winnow`) for asynchronous status transitions and clamped `trust_level` (`0–100`) updates.

---

## Technology Stack

| Layer | Technologies & Versions |
|---|---|
| **Backend** | PHP `8.5` (FrankenPHP + Laravel Octane `^2.14`), Laravel `^12.0`, Spatie Laravel Permission `^6.20`, Ziggy `^2.4` |
| **Frontend** | React `^19.0`, TypeScript `^5.7`, Inertia.js `^2.0` (`@inertiajs/react` + `inertia-laravel`), Vite `^6.4` |
| **UI & Styling** | Tailwind CSS `^4.0`, **shadcn/ui** (Radix UI primitives + CVA + `tailwind-merge`), Lucide React icons, Sonner toast notifications |
| **Geospatial & Mapping** | PostgreSQL `18` + PostGIS `3.7`, `clickbar/laravel-magellan` `^2.0`, Leaflet `^1.9.4`, React Leaflet `^5.0` |
| **Infrastructure & Services** | Docker Compose, FrankenPHP/Caddy (auto-HTTPS + HTTP/3), Redis (`alpine`), Mailpit (dev email capture), external **Winnow** FastAPI service |
| **Testing & Code Quality** | Pest `^3.8`, Laravel Pint `^1.18`, ESLint `^9.17`, Prettier `^3.4`, Laravel Debugbar, Laravel IDE Helper |

> **Note:** TreeScope uses **Inertia.js** to connect the Laravel backend with the React + TypeScript single-page frontend.

---

## Project Structure

```text
treescope-ng/
├── app/
│   ├── Console/Commands/       # Artisan commands (e.g. `winnow:sync-pending`)
│   ├── Enums/                  # Domain enums (`ValidationStatus`)
│   ├── Http/
│   │   ├── Controllers/        # Web, Expert, Admin, Review Queue & API webhook controllers
│   │   ├── Middleware/         # Inertia shared props (auth, roles, permissions, flash)
│   │   └── Requests/           # Form requests (measurements, votes, overrides, webhooks)
│   ├── Models/                 # Eloquent models (`User`, `Tree`, `TreeMeasurement`, `TreePhoto`, `TrustLevel`, `ProcessedWinnowEvent`, …)
│   ├── Policies/               # Authorization policies (`TreeMeasurementPolicy` for withdraw & override)
│   └── Services/Winnow/        # Isolated Winnow adapter: `WinnowClient`, DTOs, Enums, RFC 9457 Exceptions, `SubmissionEnvelopeBuilder`, `WinnowRoleMapper`, `SpeciesStatsCalculator`, `MeasurementSubmissionService`, `WinnowWebhookProcessor`
├── config/
│   └── winnow.php              # Winnow API base URL, API key, project slug & timeout config
├── database/
│   ├── factories/              # Model factories (including PostGIS RFC 7946 `TreeFactory`)
│   ├── migrations/             # PostGIS, domain tables, Spatie RBAC, Winnow columns & idempotency ledger
│   └── seeders/                # Reference seeders, idempotent `RolesAndPermissionsSeeder`, two-phase offline demo seeders
├── docker/
│   └── entrypoint.sh           # Runtime upload limits, caching, auto-migrations & FrankenPHP boot
├── resources/js/
│   ├── components/             # Reusable components (`tree-map.tsx`, `inertia_paginator.tsx`, `validation-status-badge.tsx`, `flash-toaster.tsx`, shadcn `ui/*`)
│   ├── contexts/               # `panel-view-context.tsx` (User / Expert / Admin panel switcher & session persistence)
│   ├── hooks/                  # `use-permissions.ts`, mobile & appearance hooks
│   ├── layouts/                # Sidebar & header layouts
│   ├── pages/                  # Inertia pages (`user/`, `expert/`, `admin/`, `trees/`, `reviews/`, `auth/`, `settings/`)
│   └── types/                  # Shared TypeScript interfaces (`index.d.ts`)
├── routes/
│   ├── web.php                 # Root & shared route includes
│   ├── api.php                 # Stateless CSRF-exempt Winnow webhook route (`POST /api/webhooks/winnow`)
│   ├── user.php                # Citizen dashboard & `/tree-map`
│   ├── expert.php              # Expert dashboard, `/expert/tree-map` & `/expert/tree-species`
│   ├── admin.php               # Admin dashboard, users, roles & permissions
│   ├── trees.php               # Tree & measurement CRUD, withdraw, override & audit routes
│   └── reviews.php             # Review Queue & vote submission routes
├── tests/Feature/Winnow/       # Pest feature test suite (122 tests with `Http::fake()`, no live Winnow required)
├── Caddyfile                   # Public HTTPS server + internal-only `:8081` webhook listener
├── Dockerfile                  # Multi-stage build (`base`, `assets`, `dev`, `prod`)
├── compose.dev.yaml            # Local development stack (bind mount, Vite HMR, exposed DB/Redis/Mailpit)
└── compose.yaml                # Production stack (hardened non-root image, isolated DB/Redis, auto-SSL)
```

---

## Winnow Integration

TreeScope communicates with **Winnow** over a shared external Docker network (`winnow-net`):

- **Outbound (TreeScope → Winnow):** Configured via `WINNOW_BASE_URL` (default `http://winnow-api:8000`), `WINNOW_API_KEY`, and `WINNOW_PROJECT_SLUG=tree-app`.
- **Inbound Webhooks (Winnow → TreeScope):** Handled at `POST /api/webhooks/winnow` via a dedicated internal-only HTTP listener in [`Caddyfile`](Caddyfile) on port `8081` (not published to the host, no HTTPS redirect):
  ```text
  http://treescope-app:8081/api/webhooks/winnow
  ```
  Requests to `/api/webhooks/winnow` on the public HTTPS host (`{$APP_HOST_NAME}`) are explicitly rejected with `404` at the Caddy edge.

---

## Local Development Setup (Docker)

### Prerequisites

- **Docker Engine** & **Docker Compose v2**
- *(Optional, for live scoring & reviews)* Running **Winnow** instance attached to the `winnow-net` Docker network

### Step-by-Step Setup

1. **Clone the repository and create your environment file:**
   ```bash
   git clone <repository-url> treescope-ng
   cd treescope-ng
   cp .env.example .env
   ```
   Edit `.env` and set at least:
   - `WINNOW_API_KEY=<your-winnow-api-key>` (if using a live Winnow instance)
   - Optionally uncomment `COMPOSE_FILE=compose.dev.yaml` so `docker compose` defaults to the dev stack.

2. **Create the shared external Docker network (once per host):**
   ```bash
   docker network create winnow-net
   ```

3. **Build and start the development stack:**
   ```bash
   docker compose -f compose.dev.yaml up -d --build
   ```
   > **Note:** On the very first boot, `docker/entrypoint.sh` runs `php artisan migrate --force` automatically once PostGIS is healthy.

4. **Install PHP & Node dependencies (first run inside the container, since `./:/app` is mounted):**
   ```bash
   docker compose -f compose.dev.yaml exec app composer install
   docker compose -f compose.dev.yaml exec app npm install
   docker compose -f compose.dev.yaml exec app php artisan key:generate
   docker compose -f compose.dev.yaml exec app php artisan storage:link
   ```
   If you just ran `composer install` / `key:generate` for the first time, restart `app` and `vite`:
   ```bash
   docker compose -f compose.dev.yaml restart app vite
   ```

5. **Seed the offline demo dataset (30 users, 45 trees, ~160 staged measurements):**
   ```bash
   docker compose -f compose.dev.yaml exec app php artisan migrate:fresh --seed
   ```
   All seeded measurements start as `unsubmitted` (zero HTTP calls during `db:seed`). Once Winnow is running, replay them chronologically through Winnow to establish real species $\mu/\sigma$ baselines and populate the Review Queue:
   ```bash
   docker compose -f compose.dev.yaml exec app php artisan winnow:sync-pending
   ```

### Local Service Endpoints

| Service | URL / Port | Notes |
|---|---|---|
| **TreeScope Web App** | `https://treescope.localhost` | FrankenPHP with local self-signed TLS (ports `80` / `443`) |
| **Vite HMR Server** | `http://localhost:5173` | Hot-module reloading for React & Tailwind CSS |
| **Mailpit Web UI** | `http://localhost:8025` | Captures all outgoing verification & password-reset emails |
| **PostgreSQL / PostGIS** | `localhost:5432` | Credentials from `.env` (`treescope` / `treescope`) |
| **Redis** | `localhost:6379` | Sessions, cache & queues |

### Seeded Demo Accounts

| Account | Email | Password | Role | Initial Trust Level |
|---|---|---|---|---|
| `TreeScope` | `admin@treescope.de` | `a.b.123456` | `Super Admin` | `100` (Trusted) |
| `AdminUser` | `moderator@treescope.de` | `password` | `Admin` | `100` (Trusted, override-only) |
| `ExpertUser` | `expert@treescope.de` | `password` | `Expert` | `85` (Trusted) |
| `TrustedCitizen` | `trusted.citizen@treescope.de` | `password` | `User` | `55` (Partially Trusted) |
| `NewCitizen` | `new.citizen@treescope.de` | `password` | `User` | `10` (Untrusted) |

> **Security notice:** These demo accounts (especially the `Super Admin` account `admin@treescope.de`) use well-known development passwords. **Never** run `UserSeeder` in production — or change the `Super Admin` password immediately if any seeded account is ever exposed outside localhost.

---

## Production Deployment (Docker)

The production target (`target: prod` in [`Dockerfile`](Dockerfile) via [`compose.yaml`](compose.yaml)) builds a hardened, self-contained image:

- Multi-stage Vite production asset compilation (`node:22-alpine`) copied into the PHP runtime image (no Node.js in production).
- Composer installed with `--no-dev --classmap-authoritative`, then the `composer` binary is removed from the final image.
- Runs as a non-root `treescope` user with `CAP_NET_BIND_SERVICE` and `expose_php = Off`.
- FrankenPHP / Caddy automatically provisions and renews **Let's Encrypt TLS** certificates for `APP_HOST_NAME`, enforces HTTPS redirects, enables HTTP/3 (QUIC), and injects HSTS headers.
- PostgreSQL and Redis have **no host ports exposed** (accessible only inside the Docker network).

### Deployment Checklist

1. **Prepare `.env` for production:**
   ```env
   APP_ENV=production
   APP_DEBUG=false
   DEBUGBAR_ENABLED=false
   APP_HOST_NAME=treescope.example.org
   APP_URL=https://treescope.example.org
   APP_KEY=base64:<generated-32-byte-key>

   DB_PASSWORD=<strong-random-password>

   # Configure a real SMTP provider instead of Mailpit
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.example.org
   MAIL_PORT=587
   MAIL_USERNAME=<smtp-user>
   MAIL_PASSWORD=<smtp-password>
   MAIL_FROM_ADDRESS=noreply@treescope.example.org

   WINNOW_BASE_URL=http://winnow-api:8000
   WINNOW_API_KEY=<production-winnow-api-key>
   WINNOW_PROJECT_SLUG=tree-app
   ```
   > **Security note on `compose.yaml`:** `mailpit` is included for internal/VPN demo deployments (so testers can view verification emails without an external SMTP server). For public production deployments, remove the `mailpit` service once real SMTP is configured, or restrict port `8025` to loopback (`127.0.0.1:8025:8025`).

2. **Ensure the shared internal network exists:**
   ```bash
   docker network create winnow-net
   ```

3. **Build and launch the production stack:**
   ```bash
   docker compose up -d --build
   ```
   On startup, `docker/entrypoint.sh` automatically caches Laravel config/events, applies pending database migrations (`php artisan migrate --force`), derives PHP/Caddy upload limits from `MAX_PHOTO_SIZE_MB` and `MAX_PHOTOS_PER_MEASUREMENT`, and starts FrankenPHP Octane.

4. **Seed required reference data (first deployment only — do NOT run dummy demo seeders in production):**
   ```bash
   docker compose exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force
   docker compose exec app php artisan db:seed --class=TrustLevelSeeder --force
   docker compose exec app php artisan db:seed --class=TreeSpeciesSeeder --force
   docker compose exec app php artisan db:seed --class=TreeConditionSeeder --force
   docker compose exec app php artisan db:seed --class=TreeLocationConfidenceSeeder --force
   ```
   Then create your initial `Super Admin` account by registering through `/register` and promoting it via Tinker:
   ```bash
   docker compose exec app php artisan tinker --execute="App\Models\User::where('email', 'admin@example.org')->firstOrFail()->syncRoles(['Super Admin']);"
   ```

5. **Configure Winnow's webhook URL** for `tree-app` to:
   ```text
   http://treescope-app:8081/api/webhooks/winnow
   ```

---

## Common Commands Reference

Prefix the commands below with `docker compose -f compose.dev.yaml exec app` in local development (or `docker compose exec app` in production).

### Database, Seeding & Winnow Sync

| Goal | Command |
|---|---|
| Run pending migrations | `php artisan migrate` |
| Wipe DB, re-migrate & load full offline demo dataset | `php artisan migrate:fresh --seed` |
| Idempotently sync RBAC roles & permissions without wiping data | `php artisan db:seed --class=RolesAndPermissionsSeeder` |
| Replay all `unsubmitted` measurements to Winnow (chronological) | `php artisan winnow:sync-pending` |
| Replay at most `N` pending measurements | `php artisan winnow:sync-pending --limit=10` |
| Open interactive Laravel REPL | `php artisan tinker` |

### Running the Pest Test Suite

`phpunit.xml` enforces an isolated `treescope_testing` database (provisioned automatically by `compose.dev.yaml` via `docker/postgres/init-testing-db.sql` and never created in production `compose.yaml`) along with in-memory `array` cache/session/mail drivers and `sync` queues. Running tests never touches your local `treescope` development database and requires no live Winnow instance (`Http::fake()`):

```bash
docker compose -f compose.dev.yaml exec app php artisan test
```

### Frontend, Code Quality & Server Validation

| Goal | Command |
|---|---|
| TypeScript type check | `npm run types` (`tsc --noEmit`) |
| Build production frontend assets | `npm run build` |
| ESLint check & auto-fix | `npm run lint` |
| Prettier formatting check / write | `npm run format:check` / `npm run format` |
| PHP code style check (changed files) / auto-fix | `./vendor/bin/pint --dirty --test` / `./vendor/bin/pint` |
| Validate `Caddyfile` syntax | `frankenphp validate --config /app/Caddyfile` |
| Regenerate Laravel IDE Helper files | `php artisan ide-helper:generate && php artisan ide-helper:meta && php artisan ide-helper:models --write --reset` |

---

## Security & Safe Dependency Maintenance

Because TreeScope relies on PHP, Composer packages, Node.js/npm packages, and container base images, apply security patches regularly using **semver-safe updates** (patch & minor releases only — avoiding unintended breaking major upgrades).

### 1. PHP Runtime, FrankenPHP & OS Security Patches (Docker Base Images)

The container images (`dunglas/frankenphp:php8.5`, `postgis/postgis:18-3.7`, `redis:alpine`) are pinned to their major/minor release lines. Pulling fresh images installs upstream **PHP 8.5.x security patches**, **Caddy/FrankenPHP fixes**, and **Debian/Alpine OS security updates** without jumping to a breaking major PHP version:

```bash
# Pull latest patched base images and rebuild without stale layers
docker compose build --pull --no-cache
docker compose up -d
```

Verify the active PHP version inside the container:
```bash
docker compose exec app php -v
```

### 2. PHP Dependencies (Composer — Safe Patch & Minor Updates)

1. **Check for known security advisories first:**
   ```bash
   docker compose -f compose.dev.yaml exec app composer audit
   ```
2. **Inspect available updates without modifying anything:**
   ```bash
   docker compose -f compose.dev.yaml exec app composer outdated --direct
   ```
3. **Apply safe patch/minor updates** (respects caret `^` bounds in `composer.json` and will **not** jump to breaking major versions):
   ```bash
   # Update all packages safely within existing major versions
   docker compose -f compose.dev.yaml exec app composer update --with-all-dependencies

   # Or update only one vulnerable package + its dependencies
   docker compose -f compose.dev.yaml exec app composer update vendor/package --with-dependencies
   ```
4. **Verify before committing `composer.lock`:** Run `composer audit`, the full Pest test suite, and `./vendor/bin/pint --dirty --test`.

### 3. JavaScript / React Dependencies (npm — Safe Patch & Minor Updates)

1. **Audit for known vulnerabilities:**
   ```bash
   docker compose -f compose.dev.yaml exec app npm audit
   ```
2. **Inspect outdated packages** (`Wanted` = safe within `package.json` semver range; `Latest` = may include breaking major versions):
   ```bash
   docker compose -f compose.dev.yaml exec app npm outdated
   ```
3. **Apply safe patch/minor updates only:**
   ```bash
   # Safe: updates lockfile only within non-breaking semver ranges
   docker compose -f compose.dev.yaml exec app npm update

   # Apply non-breaking security fixes ONLY (NEVER use `--force` blindly!)
   docker compose -f compose.dev.yaml exec app npm audit fix
   ```
   > **Warning:** Avoid running `npm audit fix --force` blindly — `--force` can upgrade packages across breaking major versions (e.g. React, Vite, Tailwind, or Inertia) and break the build. If a vulnerability only exists in a deep transitive dependency with no non-breaking fix yet, inspect `npm ls <package>` and consider pinning a patched version via `"overrides"` in `package.json` after verifying compatibility.

4. **Verify before committing `package-lock.json`:**
   ```bash
   docker compose -f compose.dev.yaml exec app npm run types
   docker compose -f compose.dev.yaml exec app npm run lint
   docker compose -f compose.dev.yaml exec app npm run build
   ```

### 4. Planned Major Upgrades (e.g. Laravel, React, PHP)

Perform major version upgrades deliberately on a separate Git branch following the official upgrade guides (Laravel, Inertia, React, Tailwind), never bundled inside routine security patches.

### 5. Built-In Security Hardening Overview

- `expose_php = Off` in PHP configuration (hides PHP version headers).
- Non-root `treescope` container user and stripped Composer binary in `target: prod`.
- Automatic HTTPS redirect and `Strict-Transport-Security` (HSTS) header enforced in [`Caddyfile`](Caddyfile).
- PostgreSQL and Redis isolated from host ports in `compose.yaml`.
- Public requests to `/api/webhooks/winnow` blocked with `404` at the reverse-proxy edge; webhooks accepted exclusively via the internal Docker listener `:8081`.
- Dynamic runtime upload size caps (`MAX_PHOTO_SIZE_MB` × `MAX_PHOTOS_PER_MEASUREMENT`) synchronized between Laravel, PHP (`upload_max_filesize` / `post_max_size`), and Caddy (`request_body max_size`).

---

## License

This project is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
