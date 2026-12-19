#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

ENV_FILE="${DEPLOY_ENV_FILE:-$ROOT/.deploy.env}"

if [[ ! -f "$ENV_FILE" ]]; then
    echo "Missing $ENV_FILE — copy .deploy.env.example and set DEPLOY_SSH and DEPLOY_REMOTE_BUILD_DIR." >&2
    exit 1
fi

# shellcheck disable=SC1090
source "$ENV_FILE"

if [[ -z "${DEPLOY_SSH:-}" || -z "${DEPLOY_REMOTE_BUILD_DIR:-}" ]]; then
    echo "DEPLOY_SSH and DEPLOY_REMOTE_BUILD_DIR must be set in $ENV_FILE." >&2
    exit 1
fi

echo "==> npm run build"
npm run build

REMOTE="${DEPLOY_SSH}:${DEPLOY_REMOTE_BUILD_DIR}"

echo "==> ship public/build to ${REMOTE}"
if command -v rsync >/dev/null 2>&1; then
    rsync -az --delete "${ROOT}/public/build/" "${REMOTE}/"
else
    echo "rsync not found — using ssh rm + scp"
    ssh "${DEPLOY_SSH}" "rm -rf ${DEPLOY_REMOTE_BUILD_DIR} && mkdir -p ${DEPLOY_REMOTE_BUILD_DIR}"
    scp -r "${ROOT}/public/build/." "${REMOTE}/"
fi

echo "==> assets shipped"