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

Follow these steps in order.

1. **Commit and push** your branch.

2. In **Cloudways**, trigger **Start Deployment** to pull the code.

3. On your **local machine** (server Node is v20 and cannot reliably build; use **local Node 22**):

    ```bash
    npm run build
    ```

4. **SSH** into the server from your local terminal:

    ```bash
    ssh <user>@<server-ip>
    ```

5. **Copy built assets** up from your local project root:

    ```bash
    scp -r public/build <user>@<server-ip>:~/public_html/public/
    ```

6. **On the server**, run migrations with PHP 8.4, then clear caches:

    ```bash
    php8.4 artisan migrate --force
    php8.4 artisan optimize:clear
    ```

### Deploy notes

- **`deploy.sh`** on the server pins PHP 8.4 via a PATH shim (the bare `php` on the box is 8.2). It also attempts `npm run build`, which **currently fails** on the server’s older Node — that’s why **assets are built locally** and copied up with `scp`.
- **Always back up the production database** before deploying.
- **Never run a destructive migration** (e.g. dropping a column) until any required **data backfill** has been verified on a copy of production data.
