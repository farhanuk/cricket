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

Production uses **Node 22 locally** for the frontend; the server only runs PHP (Cloudways ships Node v20, which is too old for **vite-plus**). Build assets on your machine and ship them; pull PHP code separately.

### One-time local setup

Copy `.deploy.env.example` to **`.deploy.env`** (gitignored) and set:

| Key                       | Purpose                                                |
| ------------------------- | ------------------------------------------------------ |
| `DEPLOY_SSH`              | SSH target, e.g. `user@server-ip`                      |
| `DEPLOY_REMOTE_BUILD_DIR` | Remote build folder, e.g. `~/public_html/public/build` |

### Ship a release

1. **Commit and push** your branch (or merge to the branch Cloudways deploys).

2. **Local — build and upload assets** (requires Node 22):

    ```bash
    npm run deploy:assets
    ```

    This runs `npm run build`, then syncs `public/build/` to the server (`rsync -az --delete`, or `rm` + `scp` if `rsync` is missing).

3. **Cloudways — Start Deployment** (or equivalent git pull) so application code updates on the server.

4. **Server — PHP deploy** (SSH into the app root, then):

    ```bash
    bash deploy.sh
    ```

    `deploy.sh` runs `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and `php artisan optimize:clear`. It pins PHP 8.4 via a PATH shim (system `php` is 8.2). It does **not** run npm or build the frontend.

### Deploy notes

- Run **`npm run deploy:assets`** whenever frontend or PWA assets change; run **`deploy.sh`** whenever PHP, migrations, or Composer deps change. For a full release, do both (assets can go before or after the git pull, as long as the matching code is live).
- **Always back up the production database** before deploying.
- **Never run a destructive migration** (e.g. dropping a column) until any required **data backfill** has been verified on a copy of production data.
