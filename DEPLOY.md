# Production deployment

## Environment

Copy `.env.example` to `.env` on the server and set production values before the first deploy.

Required keys:

- `APP_KEY` — generate with `php artisan key:generate`
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL` — your public site URL (HTTPS recommended)
- `DB_CONNECTION` — `sqlite` (production) or `mysql` as configured
- For MySQL: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`

`APP_DEBUG` must be `false` in production. Never deploy with debug mode enabled.

## Primary: GitHub Actions

Push to **`main`** (or run the **deploy** workflow manually) after configuring secrets:

- `SSH_PRIVATE_KEY`
- `SSH_HOST`
- `SSH_USER`
- `DEPLOY_PATH` — path segment under home, e.g. `public_html`

The workflow runs tests, builds assets on Node 22, rsyncs code + `public/build` to `~/${DEPLOY_PATH}/`, then executes `bash deploy.sh` on the server.

See **README.md → Deployment** for the full sequence and rsync exclusions.

Run `php artisan storage:link` once on the server if `public/storage` is not linked yet.

Restart your PHP application server / queue workers after deployment if you cache config at the platform layer.

## Manual fallback

- **Local (Node 22):** `npm run deploy:assets` — uses `.deploy.env` to rsync `public/build/` only.
- **Cloudways:** Start Deployment (git pull) if you are not using Actions for code.
- **Server:** `bash deploy.sh` — Composer (`--no-dev`), SQLite backup when applicable, `migrate --force`, `optimize:clear`.

## PWA

The frontend build generates a web app manifest and service worker under `public/build/`. The service worker precaches built static assets only; API routes are not cached offline.

Production bundles are built in the **deploy** GitHub Action (or via `npm run deploy:assets` manually).
