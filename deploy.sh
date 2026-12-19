#!/usr/bin/env bash
set -e # stop on first error

# Force `php` to mean 8.4 for this script and every subprocess it spawns
# (the bare `php` on the box is 8.2).
PHP84=/usr/bin/php8.4
SHIM_DIR="$(pwd)/.deploy-bin"
mkdir -p "$SHIM_DIR"
ln -sf "$PHP84" "$SHIM_DIR/php"
export PATH="$SHIM_DIR:$PATH"

echo "==> composer install"
composer install --no-dev --optimize-autoloader

echo "==> sqlite backup (if present)"
mkdir -p storage/db-backups
if [[ -f database/database.sqlite ]]; then
    cp database/database.sqlite "storage/db-backups/db-$(date +%Y%m%d-%H%M%S).sqlite"
fi

echo "==> migrate"
php artisan migrate --force

echo "==> optimize:clear"
php artisan optimize:clear

echo "==> DONE"