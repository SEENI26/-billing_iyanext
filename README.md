# Iyanext Billing

Billing and business management for many kinds of Indian businesses, in one application. A Super
Admin sets a business up in the console: what kind of shop it is, its modules, its owner and its subscription. The owner
gets an invitation by email and finds the modules, product form and bill columns that suit the shop already in place.

**Built so far:**

- Phase 1, the foundation: businesses kept apart, sign-in, staff and roles, settings, and the platform console.
- Setting up businesses from the console: a step-by-step wizard, modules and what they depend on, owner invitations,
  subscriptions with limits, activating, suspending and archiving, and a history of every change. Signing up on the
  public page only sends a request; nothing opens until a Super Admin activates it.
  See the [design](docs/superpowers/specs/2026-12-25-super-admin-provisioning-design.md).
- Phase 2, part 1 of 4: products, customers, suppliers, stock with corrections and approval, and bringing in lists from
  a spreadsheet (CSV).

**Not here yet:** bills, payments and printing (part 2), purchases (part 3), the old app's data and dues (part 4), industry-only screens, GST returns and E-Way
Bills, and reports. See section 14 of the [platform design](docs/superpowers/specs/2026-12-25-multi-industry-billing-platform-design.md)
and the [Phase 2 design](docs/superpowers/specs/2026-12-25-phase-2-common-modules-design.md).

| Folder | What it holds |
|---|---|
| `backend/` | The API: Laravel 13, PHP 8.5. One folder per area in `app/Modules/`. |
| `frontend/apps/tenant` | What businesses use: React, English and Tamil |
| `frontend/apps/platform` | The console for running the platform: React, English |
| `frontend/packages/ui` | Shared components, translations, the form and bill drawn from configuration |
| `docs/` | [Industries, modules and fields](docs/configuration.md), [database](docs/database.md), API (`openapi.json`), design and plan |
| `scripts/` | Everything you run by hand |

## Start it

You need macOS with Homebrew, PHP 8.5, Composer, Node 26 and `brew install mysql@8.4`.

```sh
scripts/dev.sh
```

The first run creates a MySQL data folder in `.local/` with random passwords, writes `backend/.env` and
`backend/.env.testing`, installs packages, and loads the industries. Then open:

- Console: http://localhost:5174, after creating yourself an administrator with the command below. Set up a business
  there and activate it.
- Business app: http://localhost:5173, where its owner signs in after opening the invitation.

```sh
cd backend && php artisan platform:create-admin you@example.com --name="Your name"
```

Emails are written to `backend/storage/logs/laravel.log` in development, including invitations and
password-reset links.

## Test it

```sh
scripts/test-summary.sh            # API, on its own database (add --filter=name for some)
cd frontend && npm run typecheck && npm test
cd frontend && npm run e2e         # real browser, on its own database and ports
cd frontend && SHOTS=/tmp/shots npm run e2e -- look   # pictures of every screen, three sizes, both languages
```

Search speed with 20,000 products in each of two businesses is measured apart from the rest, with nothing else running:
`cd backend && php artisan test tests/Performance` (about 25 seconds).

If ports 5183 and 5184 are taken, set `E2E_PORT=5283` for the browser tests. They need `npx playwright install chromium` once. Rate limits do not act in them; `RateLimitTest` checks those.

## Rules the tests enforce

- Every table a business owns has a required `tenant_id`, links through `(tenant_id, id)`, and a scoped model.
- Every new business route needs an entry in `backend/tests/Isolation/IsolationCases.php`, which tries it as another
  business. Every public route must be listed in `RouteCoverageTest.php`. Leaving one out fails the build.
- No industry name may appear in frontend code. What differs between industries is configuration.
- Every text exists in English and Tamil.

After changing routes: `cd backend && php artisan scramble:export --path=../docs/openapi.json`.
After a migration: `php scripts/db-docs.php`.

## Looking after it

- `php artisan stock:check` compares every stock balance with its movements and changes nothing. It should always say
  they match.
- `php artisan search:rebuild` rewrites the text that search looks in. Only needed after changing which fields are
  searchable directly in the database.

## Before going live

Phase 6 covers deployment. These settings already matter:

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, and `SESSION_SECURE_COOKIE=true`.
- `TENANT_APP_URL`, `PLATFORM_APP_URL` and `SANCTUM_STATEFUL_DOMAINS` name the two real addresses. Each site must pass
  `/api` and `/sanctum` to Laravel on its own address, as the development server does.
- Tell Laravel which proxies to trust. Until then every visitor behind a proxy looks like one address, and they share
  one sign-in and sign-up limit.
- Give the application the database user that can only read and write rows; run migrations with the other one
  (`php artisan migrate --database=migrator`).
- Keep `php artisan queue:work --tries=3` running (restarted by the system if it stops, and after each release). Without
  it an imported list stays at "checked 0 rows".
- Set real mail settings. Leave `CACHE_LIMITER` unset.
- In production the console refuses administrators who have not set up an authenticator app.
- Run `php artisan schedule:run` every minute (cron). At 01:30 (UTC) it writes a compressed backup of the database to
  `backend/storage/app/private/backups` and keeps the newest 14. Set `MYSQLDUMP_PATH` if `mysqldump` is not on the path.
  Those files are on the same machine and hold every business's data: copy them somewhere else, encrypted, every day.
  The schedule and the backup start other programs, so PHP must allow `proc_open`; some shared hosts switch it off. After
  a release, run `php artisan backup:database` once and look for the file.
- Copy `backend/storage/app` as well. It holds logos, product pictures and imported files, which the database backup does
  not contain. Imported files are not cleared away by themselves yet.

### Putting a backup back

`php artisan backup:database` makes one at any time. To restore, always into a new, empty database first:

1. `php artisan down`, and stop the queue worker.
2. Create an empty database, for example `iyanext_restored`, with `utf8mb4`, and give the application's user its rights on it.
3. `gunzip -c backend/storage/app/private/backups/<file>.sql.gz | mysql --default-character-set=utf8mb4 -u <admin> -p iyanext_restored`
4. Set `DB_DATABASE=iyanext_restored`, run `php artisan config:clear`, and `php artisan migrate --database=migrator` if the
   code is newer than the backup.
5. Sign in and check a business, then `php artisan up` and start the worker. Keep the old database until you are sure.
