#!/usr/bin/env bash
# Starts everything for development: database, API, background worker and both web apps. Ctrl+C stops the API and the apps;
# the database keeps running (scripts/dev-db.sh stop). The first run also installs and sets up what is missing.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"

# make_env <file> <app env> <database> <user> <password>: from .env.example, never over an existing file.
make_env() {
  [ -f "$1" ] && return
  (umask 077
   sed -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" -e "s|^APP_ENV=.*|APP_ENV=$2|" -e "s|^DB_DATABASE=.*|DB_DATABASE=$3|" \
       -e "s|^DB_USERNAME=.*|DB_USERNAME=$4|" -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$5|" -e "s|^DB_MIGRATOR_PASSWORD=.*|DB_MIGRATOR_PASSWORD=$DB_MIGRATOR_PASSWORD|" \
       "$ROOT/backend/.env.example" > "$1")
  echo "created ${1#"$ROOT"/}"
}

"$ROOT/scripts/dev-db.sh" init
. "$ROOT/.local/db.env"
make_env "$ROOT/backend/.env" local iyanext iyanext_app "$DB_APP_PASSWORD"
make_env "$ROOT/backend/.env.testing" testing iyanext_test iyanext_migrator "$DB_MIGRATOR_PASSWORD"
[ -d "$ROOT/backend/vendor" ] || (cd "$ROOT/backend" && composer install --no-interaction)
[ -d "$ROOT/frontend/node_modules" ] || (cd "$ROOT/frontend" && npm ci)

cd "$ROOT/backend"
php artisan migrate --database=migrator --force
php artisan db:seed --force

PIDS=()
# PHP does not stop its own workers, so stop the children of each program first.
stop() { trap - EXIT; for p in "${PIDS[@]}"; do pkill -P "$p" 2>/dev/null || true; kill "$p" 2>/dev/null || true; done; wait 2>/dev/null || true; }
trap stop EXIT
trap 'exit 0' INT TERM
# PHP itself, not `artisan serve`: that leaves its workers running after it is stopped.
(cd public && PHP_CLI_SERVER_WORKERS=4 exec php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >/dev/null 2>&1) & PIDS+=($!)
# Imports and other long work.
php artisan queue:work --tries=3 --quiet & PIDS+=($!)
(cd "$ROOT/frontend" && exec node_modules/.bin/vite apps/tenant --clearScreen false) & PIDS+=($!)
(cd "$ROOT/frontend" && exec node_modules/.bin/vite apps/platform --clearScreen false) & PIDS+=($!)
echo "Business app http://localhost:5173   Console http://localhost:5174   API http://localhost:8000/api/v1"
wait
