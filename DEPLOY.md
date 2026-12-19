# Production deployment

## Environment

Copy `.env.example` to `.env` and set production values before deploying.

Required keys:

- `APP_KEY` — generate with `php artisan key:generate`
- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_URL` — your public site URL (HTTPS recommended)
- `DB_CONNECTION=mysql`
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`

`APP_DEBUG` must be `false` in production. Never deploy with debug mode enabled.

## Deploy steps

See **README.md → Deployment**. Summary:

- **Local (Node 22):** `npm run deploy:assets` — builds and rsyncs `public/build/` using `.deploy.env`.
- **Cloudways:** pull code (Start Deployment).
- **Server:** `bash deploy.sh` — Composer, migrations, `optimize:clear` (no npm on the server).

Run `php artisan storage:link` once on the server if `public/storage` is not linked yet.

Restart your PHP application server / queue workers after deployment so cached config and routes are picked up.

## PWA

The frontend build generates a web app manifest and service worker under `public/build/`. The service worker precaches built static assets only; API routes are not cached offline.

After frontend changes, run `npm run deploy:assets` locally so the service worker and precache list match the bundle on production.
