#!/usr/bin/env bash
set -e  # stop on first error

# Use PHP 8.4 explicitly — the server's bare `php` can default to an older version
PHP_BIN=/usr/bin/php8.4

# NOTE: update this path if you change the server's Node version via nvm
export PATH="$HOME/.nvm/versions/node/v22.23.2/bin:$PATH"

echo "==> composer install"
$PHP_BIN "$(command -v composer)" install --no-dev --optimize-autoloader

# remove recurring skeleton leftovers so the build can't trip on them
rm -f vite.config.js resources/js/bootstrap.js config/sanctum.php

# only run npm ci if package-lock.json changed since last deploy
LOCK_HASH=$(sha1sum package-lock.json | awk '{print $1}')
STORED_HASH=$(cat storage/.npm-lock-hash 2>/dev/null || echo "none")
if [ "$LOCK_HASH" != "$STORED_HASH" ]; then
  echo "==> package-lock changed -> npm ci"
  npm ci
  echo "$LOCK_HASH" > storage/.npm-lock-hash
else
  echo "==> package-lock unchanged -> skipping npm ci"
fi

echo "==> npm run build"
npm run build

echo "==> migrate + cache"
$PHP_BIN artisan migrate --force
$PHP_BIN artisan config:cache
$PHP_BIN artisan route:cache
$PHP_BIN artisan view:cache
$PHP_BIN artisan optimize:clear

echo "==> DONE"
