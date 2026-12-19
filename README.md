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

The server runs **PHP only** (Cloudways Node v20 is too old for **vite-plus**). Frontend assets are built on **Node 22** in CI or locally, then copied to production.

### Primary: GitHub Actions (push to `main`)

Workflow: [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml)

On every push to **`main`** (and via **Actions → deploy → Run workflow**), the runner:

1. Installs PHP 8.4 + Composer and Node 22 + `npm ci`
2. Runs **`php artisan test`** and **`npm run test:js`** — deploy stops if either fails
3. Runs **`npm run build`**
4. SSHs to Cloudways, clears `public/build`, **rsyncs** the repo (including `public/build`) without `--delete`, excluding `.env`, `storage/`, SQLite files, `vendor`, etc.
5. SSHs and runs **`bash deploy.sh`** (Composer prod install, SQLite backup under `storage/db-backups/`, migrate, `optimize:clear`)

Add these **repository secrets** (Settings → Secrets and variables → Actions):

| Secret            | Purpose                                           |
| ----------------- | ------------------------------------------------- |
| `SSH_PRIVATE_KEY` | Private key for SSH (PEM), matching a server user |
| `SSH_HOST`        | Server hostname or IP                             |
| `SSH_USER`        | SSH username (e.g. Cloudways master user)         |
| `DEPLOY_PATH`     | App root **under** `~`, e.g. `public_html`        |

`DEPLOY_PATH` must match the directory where `deploy.sh` lives (`~/${DEPLOY_PATH}`).

### Manual fallback

Use when CI is unavailable or you need a targeted asset-only push.

1. Copy `.deploy.env.example` to **`.deploy.env`** (gitignored): `DEPLOY_SSH`, `DEPLOY_REMOTE_BUILD_DIR`.

2. **Assets only** (local Node 22):

    ```bash
    npm run deploy:assets
    ```

3. **Code** — Cloudways **Start Deployment** (git pull) or rely on your own rsync.

4. **Server** — SSH to the app root:

    ```bash
    bash deploy.sh
    ```

### Deploy notes

- **`deploy.sh`** pins PHP 8.4 via a PATH shim; it does **not** run npm.
- Before migrate, **`deploy.sh`** copies `database/database.sqlite` to `storage/db-backups/db-YYYYMMDD-HHMMSS.sqlite` when that file exists.
- **Never run a destructive migration** until any required **data backfill** is verified on a copy of production data.
