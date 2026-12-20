# Stumped

Stumped is an app for scoring and running an indoor 8-a-side pairs-format cricket league: **12 overs** per innings (**4 pairs × 3 overs** each), with **outs deducting −1 through −5** from the striker’s score while batters **stay in**. Seasons organise fixtures and stats across a **shared pool of teams** (home/away on each match). **Super admins** manage seasons and users; **season managers** work within assigned seasons. A **public read-only** view exposes standings and leaderboards (optional shared password, `noindex`).

## Stack

- **Backend:** Laravel 13, PHP 8.4
- **Frontend:** Inertia.js, React 19, TypeScript
- **UI:** Tailwind CSS, shadcn/ui
- **Database:** SQLite (local and production)
- **Production:** [Cloudways](https://www.cloudways.com/) — **stumped.uk**

## Local development

1. Serve with **[Laravel Herd](https://herd.laravel.com/)** (this repo is expected at **cricket.test**).
2. Copy `.env.example` to `.env`, generate the app key, and run `php artisan migrate` (and seed if you use one).
3. Install JS deps and run the Vite dev server:

    ```bash
    npm install
    npm run dev
    ```

4. **Tests** (one-shot; do not use watch mode):

    ```bash
    php artisan test
    npm run test:js
    ```

## Key concepts

| Topic             | Notes                                                                                                                                                                                                               |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Roles**         | `super_admin` — seasons, users, full access. `season_manager` — access only to assigned seasons.                                                                                                                    |
| **Seasons**       | Primary organising unit; fixtures and stats are scoped by season (or all-time on the public view).                                                                                                                  |
| **Fixtures**      | Two sides: **home** and **away** teams from the shared team list. Match label is `Home vs Away` (away missing → `TBC`). Standings need both teams set and a completed two-innings result.                           |
| **Guest players** | `is_guest` ringers / numbered slots for rosterless sides; scoreable in-match and on scorecards, **hidden** from roster UIs, **excluded** from leaderboards. Orphans can be removed with `php artisan guests:prune`. |
| **Deliveries**    | Every ball is a delivery row; innings totals, cards, and leaderboards are derived from deliveries (and batting blocks for pairs), not from a single “club” team on the season.                                      |
| **Public view**   | Read-only home page: seasons/teams filters, standings, batting/bowling tables. Gate via `PUBLIC_VIEW_REQUIRE_PASSWORD` in config/env.                                                                               |

## Deployment

### Why assets build in CI (not on the server)

Cloudways ships **Node v20**; **vite-plus** needs **Node 22**. The app server never runs `npm run build`. Assets are compiled on the **GitHub Actions** runner (or on your laptop for the manual fallback), then rsynced to production. **`deploy.sh`** on the server only runs Composer, SQLite backup, migrations, and cache clears, with **`php` pinned to 8.4** via a PATH shim.

### Primary: push to `main`

Workflow: [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml)

**Trigger:** every push to **`main`**, or **Actions → deploy → Run workflow** (`workflow_dispatch`) to re-ship without a new commit. **Concurrency** (`deploy-${{ github.ref }}`, cancel in progress) stops overlapping deploys for the same branch.

**Pipeline:**

1. PHP **8.4** + `composer install`; Node **22** + `npm ci`
2. **`npm run build`** (writes `public/build/manifest.json` — required before Inertia feature tests)
3. **`php artisan test`** and **`npm run test:js`** — deploy aborts if either fails
4. SSH: clear remote `public/build`, then **rsync** the checkout (including `public/build`) to `~/${DEPLOY_PATH}/` — **no `--delete`**; excludes `.env`, `storage/`, SQLite files, `vendor`, `node_modules`, `.git`, `.github`, and Cloudways/chisel platform files
5. SSH: **`bash deploy.sh`** — `composer install --no-dev`, copy `database/database.sqlite` to `storage/db-backups/` when present, **`migrate --force`**, **`optimize:clear`**

**Required GitHub secrets** (Settings → Secrets and variables → Actions):

| Secret            | Purpose                                           |
| ----------------- | ------------------------------------------------- |
| `SSH_PRIVATE_KEY` | Private key for SSH (PEM), matching a server user |
| `SSH_HOST`        | Server hostname or IP                             |
| `SSH_USER`        | SSH username (e.g. Cloudways master user)         |
| `DEPLOY_PATH`     | App root **under** `~`, e.g. `public_html`        |

`DEPLOY_PATH` is where `deploy.sh` lives (`~/${DEPLOY_PATH}`).

### CI (not deploy): `tests.yml`

[`.github/workflows/tests.yml`](.github/workflows/tests.yml) runs on **pull requests** and **pushes to branches other than `main`**. It builds assets with Node 22, then runs **`composer ci:check`** (`vp check`, Pint, `php artisan test`). Pushes to **`main`** rely on **deploy.yml** for tests so the suite is not duplicated.

### Manual fallback

When GitHub Actions is unavailable:

1. **`npm run deploy:assets`** — local Node 22 build + rsync of `public/build/` (configure **`.deploy.env`** from `.deploy.env.example`)
2. **Cloudways → Start Deployment** (git pull for application code)
3. SSH to the app root: **`bash deploy.sh`**

### Deploy notes

- **Never run a destructive migration** until any required **data backfill** is verified on a copy of production data.
