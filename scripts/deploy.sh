#!/usr/bin/env bash
set -euo pipefail

BRANCH="${DEPLOY_BRANCH:-main}"

echo "Deploying branch: ${BRANCH}"

# ---------------------------------------------------------------------------
# Preflight: validate the server .env before touching the build or DB.
# Catches the class of silent failures where a feature works locally but the
# server is missing the keys it needs (e.g. apify scraper queues forever).
# ---------------------------------------------------------------------------
if [[ ! -f .env ]]; then
  echo "ERROR: .env not found in $(pwd). Create it from .env.example before deploying." >&2
  exit 1
fi

env_get() {
  # Read a key from .env: take the last assignment, drop an inline `# comment`
  # (phpdotenv treats whitespace-then-# as a comment), trim surrounding
  # whitespace, then strip one layer of surrounding quotes.
  grep -E "^${1}=" .env | tail -n1 | cut -d= -f2- \
    | sed -E 's/[[:space:]]+#.*$//' \
    | sed -E 's/^[[:space:]]+//; s/[[:space:]]+$//' \
    | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

require_env() {
  local key="$1"
  local val
  val="$(env_get "$key" || true)"
  if [[ -z "$val" ]]; then
    echo "ERROR: ${key} is not set in $(pwd)/.env — required for this deploy." >&2
    exit 1
  fi
}

require_env APP_KEY

SCRAPER_PROVIDER="$(env_get SCRAPER_PROVIDER || true)"
case "${SCRAPER_PROVIDER:-openclaw}" in
  apify)
    require_env APIFY_TOKEN
    ;;
  openclaw)
    require_env OPENCLAW_BASE_URL
    ;;
  *)
    echo "ERROR: unknown SCRAPER_PROVIDER='${SCRAPER_PROVIDER}' (expected 'apify' or 'openclaw')." >&2
    exit 1
    ;;
esac

echo "Preflight OK (scraper: ${SCRAPER_PROVIDER:-openclaw})."

git fetch origin "${BRANCH}"
git checkout "${BRANCH}"
git pull --ff-only origin "${BRANCH}"

composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
npm ci
npm run build

php artisan migrate --force

php artisan db:seed --force

php artisan optimize:clear
php artisan optimize

# Restart any running queue workers so they pick up the new code + env.
php artisan queue:restart

echo "Deploy complete."
