#!/usr/bin/env bash
# The API for browser tests, on a database of its own that is emptied at every start.
# Playwright starts this; it never touches the development database.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/.local/db.env"
PORT="${E2E_API_PORT:-8100}"
TENANT="localhost:${E2E_PORT:-5183}" CONSOLE="localhost:$((${E2E_PORT:-5183} + 1))"
export APP_ENV=local DB_DATABASE=iyanext_e2e DB_USERNAME=iyanext_migrator DB_PASSWORD="$DB_MIGRATOR_PASSWORD"
export APP_URL="http://localhost:$PORT" TENANT_APP_URL="http://$TENANT" PLATFORM_APP_URL="http://$CONSOLE"
export SANCTUM_STATEFUL_DOMAINS="$TENANT,$CONSOLE" QUEUE_CONNECTION=sync
# Emails are written to the log, where the tests read the links in them (e2e/helpers.ts).
export MAIL_MAILER=log LOG_CHANNEL=single LOG_LEVEL=debug
export PHP_CLI_SERVER_WORKERS=4
# Every test registers from one address, which the sign-up limit rightly stops. Counting in memory forgets
# after each request, so limits do not act here; tests/Feature/RateLimitTest.php checks them.
export CACHE_LIMITER=array
"$(brew --prefix mysql@8.4)/bin/mysql" --no-defaults -h127.0.0.1 -P"${DB_PORT:-3306}" -uiyanext_migrator -p"$DB_MIGRATOR_PASSWORD" \
  -e 'CREATE DATABASE IF NOT EXISTS iyanext_e2e' 2>/dev/null
# Uploads and logs of its own too, emptied at every start.
export LARAVEL_STORAGE_PATH="$ROOT/.local/e2e-storage"
rm -rf "$ROOT/.local/e2e-storage"
mkdir -p "$LARAVEL_STORAGE_PATH"/{app/private,app/public,logs,framework/{views,sessions,cache/data}}
cd "$ROOT/backend"
php artisan migrate:fresh --seeder=CatalogueSeeder --force --quiet
PLATFORM_ADMIN_PASSWORD="${E2E_ADMIN_PASSWORD:-browser-tests-1}" php artisan platform:create-admin admin@example.test --name="Test Admin" --quiet
# PHP itself, not `artisan serve`: that leaves its workers running after it is stopped.
cd public && exec php -d variables_order=EGPCS -S "127.0.0.1:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
