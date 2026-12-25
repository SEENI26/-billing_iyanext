# Phase 1: Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A business can register, pick its industry and land in an app shaped for it, with staff roles, a platform admin console, and tenant isolation proven by tests.

**Architecture:** Laravel REST API holding all business logic, on MySQL 8.4 with a shared schema and composite tenant foreign keys. A configuration engine resolves each business's modules, fields, menu and bill columns into one JSON document; two React apps (business, platform) render from it. No Node.js service in this phase.

**Tech Stack:** PHP 8.5, Laravel 13, Sanctum 4, Pest 5, Scramble (OpenAPI), MySQL 8.4 · React 19, TypeScript 7, Vite 8, Tailwind 4, React Router 8, Axios, TanStack Query 5, Zustand 5, React Hook Form, Zod 4, i18next, Radix primitives, Vitest 5, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-25-multi-industry-billing-platform-design.md`

## Global Constraints

- Every business-owned table: `tenant_id BIGINT UNSIGNED NOT NULL`, unique `(tenant_id, id)`, composite FKs `(tenant_id, parent_id)`, indexes led by `tenant_id`.
- A business-owned model queried with no tenant in context throws. It never returns all rows.
- The tenant comes only from the authenticated user's record.
- Backend checks capabilities, never industry keys. Frontend code never names an industry.
- Tests run against MySQL, never SQLite.
- API under `/api/v1`. Errors: `{ message, code, errors }`.
- All interface text exists in English and Tamil.
- Seeders load configuration only. Demo businesses exist only in local and test seeders.
- Money is `DECIMAL`, calculated with bcmath.
- No secret ever reaches the frontend.
- No git commits unless the owner asks; each task ends at a passing-tests checkpoint instead.
- Slow suites run split and in parallel (`php artisan test --parallel`; backend, frontend and lint at the same time). No test is skipped to save time.

## Review Focus

1. The same mobile typed as `+91 98765 43210`, `098765 43210` or `9876543210` is one number, at registration and sign-in. (Task 4)
2. Two registrations with the same email submitted at the same moment: one succeeds, the other gets a 422, never a 500 or a half-made business. (Task 5)
3. A module is switched off while another enabled module depends on it: refused with a message naming the dependent module. (Task 6)
4. The last active Owner deactivates or demotes themselves: refused. (Task 7)
5. A business is suspended while its staff are signed in: their next request gets the suspended notice, not data. (Task 3)

## File Structure

```
scripts/dev-db.sh                     project-local MySQL: init | start | stop | status
backend/app/Modules/
  Tenancy/     TenantContext, BelongsToTenant, TenantScope, ResolveTenant, EnsureTenantActive, Tenant
  Identity/    User, UnscopedUserProvider, IdentityLookup, RegistrationService, auth controllers, Gstin, IndianMobile
  IndustryConfig/ catalogue models, CapabilityRegistry, ConfigResolver, TenantConfigurator, AttributeValidator
  Access/      Role, PermissionRegistry, PermissionChecker, staff and role controllers
  Audit/       AuditLogger, AuditLog, PlatformAuditLog, LoginEvent
  Platform/    PlatformAdmin, console controllers, SupportSession
backend/database/catalogue/           modules/*.php, industries/*.php (configuration as arrays)
backend/tests/{Architecture,Isolation,Feature,Unit}/
frontend/packages/ui/                 components, DynamicForm, DynamicColumns, api client, i18n
frontend/apps/tenant/  frontend/apps/platform/  frontend/e2e/
```

---

### Task 1: Local environment and backend skeleton

**Files:** Create `scripts/dev-db.sh`, `backend/` (Laravel 13), `backend/.env.example`, `.gitignore`, `backend/bootstrap/app.php` changes, `backend/app/Support/ApiExceptionRenderer.php`. Test `backend/tests/Feature/HealthTest.php`.

**Interfaces — Produces:** databases `iyanext` and `iyanext_test`; MySQL users `iyanext_app` (SELECT, INSERT, UPDATE, DELETE) and `iyanext_migrator` (DDL); connection names `mysql` and `migrator`; error JSON shape; module route files auto-loaded from `app/Modules/*/routes.php` under `/api/v1`.

- [x] Write `dev-db.sh` using Homebrew `mysql@8.4` with data in `.local/mysql`, bound to `127.0.0.1:3306`. It must not register a system service.
- [x] Create the Laravel project; install Sanctum, Pest, pest-plugin-laravel, pest-plugin-arch, Scramble.
- [x] Failing test: `GET /api/v1/health` returns 200 `{status:"ok",database:"ok"}`; an unknown route returns 404 with `code: "not_found"`.
- [x] Implement; `php artisan test --parallel` passes.

### Task 2: Tenant context, scope and schema rules

**Files:** Create `Tenancy/{TenantContext,TenantScope,BelongsToTenant,MissingTenantContext}.php`, `Tenancy/Models/Tenant.php`, `Tenancy/Database/TenantTable.php`, migrations for `states`, `districts`, `plans`, `industries` (keys only), `tenants`. Test `tests/Unit/TenantScopeTest.php`, `tests/Architecture/TenantSchemaTest.php`.

**Interfaces — Produces:**
- `TenantContext::set(Tenant $t): void`, `get(): Tenant` (throws `MissingTenantContext`), `id(): int`, `clear(): void`, `run(Tenant $t, Closure $fn): mixed`
- `TenantTable::columns(Blueprint $t): void` adds id, tenant_id, FK and unique `(tenant_id, id)`
- `TenantTable::references(Blueprint $t, string $column, string $table): void` adds the composite FK
- trait `BelongsToTenant`; `Tenant::$status` enum `trial|active|suspended|cancelled`

- [x] Failing tests: query without context throws; create fills `tenant_id`; tenant A cannot `find()` B's row; assigning a foreign `tenant_id` on create or update throws; a raw insert of a child pointing at another tenant's parent is refused by MySQL (`QueryException`, error 1452).
- [x] Failing architecture tests, read from `information_schema`: every table with `tenant_id` is NOT NULL, has unique `(tenant_id, id)`, and has only composite FKs to other tenant tables; every such table's model uses the trait; `withoutGlobalScope(s)` and `DB::table(` appear only in the allowed files.
- [x] Implement; tests pass.

### Task 3: Users, sign-in and tenant middleware

**Files:** Create `Identity/Models/User.php`, `Identity/{UnscopedUserProvider,IdentityLookup}.php`, `Identity/Http/{LoginController,SessionController,PasswordController,VerifyEmailController}.php`, `Tenancy/Http/{ResolveTenant,EnsureTenantActive}.php`, `Audit/Models/LoginEvent.php`. Test `tests/Feature/Auth/*`.

**Interfaces — Produces:** guard `web` (users); middleware group `tenant` = `auth:sanctum` → `ResolveTenant` → `EnsureTenantActive` → `SubstituteBindings`, order pinned in the priority list; `IdentityLookup::byLogin(string $emailOrMobile): ?User`. Routes: `POST auth/login|logout|forgot-password|reset-password|change-password`, `GET auth/me`, `GET|DELETE auth/sessions[/{id}]`.

- [x] Failing tests: sign in by email and by mobile; wrong password 422 with one generic message and a `login_events` row; sixth failure in a minute 429; signed-in user with `must_change_password` gets 403 `password_change_required` everywhere except change-password, me and logout; deactivated user's open session gets 401; suspended tenant gets 403 `tenant_suspended`, including for a session opened before suspension; a user can revoke only their own sessions.
- [x] Failing test: a record id in the URL is resolved inside the tenant (another tenant's id gives 404).
- [x] Implement; tests pass.

### Task 4: Indian identifiers

**Files:** Create `Identity/Support/{Gstin,IndianMobile}.php`, rules `ValidGstin`, `ValidIndianMobile`, seeder for the states and their GST codes. Test `tests/Unit/{GstinTest,IndianMobileTest}.php`.

**Interfaces — Produces:** `Gstin::isValid(string $g): bool`, `Gstin::stateCode(string $g): string`, `IndianMobile::normalise(string $raw): ?string` (10 digits starting 6–9, or null).

- [x] Failing tests: `27AAPFU0939F1ZV` valid; the same with last character `A` invalid; lower case accepted and upper-cased; 14 characters invalid; state code `27`. All three mobile forms in Review Focus 1 normalise to `9876543210`; `1234567890` gives null.
- [x] Implement. Check digit: base-36 values multiplied by alternating 1, 2; sum of quotient and remainder by 36; digit = `(36 − sum mod 36) mod 36`.

### Task 5: Configuration catalogue and resolver

**Files:** Create catalogue migrations and models listed in spec section 10, `IndustryConfig/{CapabilityRegistry,ConfigResolver,CatalogueSeeder}.php`, `database/catalogue/modules/*.php`, `database/catalogue/industries/*.php`. Test `tests/Feature/Config/*`, `tests/Unit/ConfigResolverTest.php`.

**Interfaces — Produces:** `ConfigResolver::for(Tenant $t): EffectiveConfig` with `modules`, `capabilities`, `menu`, `fields[entity]`, `documentColumns[type]`, `widgets`, `version`; `EffectiveConfig::has(string $capability): bool`; `EffectiveConfig::forUser(User $u): array`; `GET /api/v1/tenant/config`; `GET /api/v1/industries` (public).

- [x] Failing tests: solar sales columns are exactly Product, Model, Capacity, Serial Number, Quantity, Rate, GST, Amount; grocery Product, Barcode, Quantity, MRP, Discount, GST, Amount; spare parts Part Number, Brand, Compatible Vehicle, Quantity, Rate, GST, Amount; ice cream has flavour and size and no serial number; stationery has pack units and price tiers; every seeded module and industry has English and Tamil labels; all 15 industries resolve; a module the plan excludes is absent; a module globally off is absent; changing a module bumps `version`.
- [x] Failing architecture test: no industry key string appears in `app/` outside seeders.
- [x] Implement with per-tenant cache keyed by version; tests pass.

### Task 6: Registration and business settings

**Files:** Create `Identity/RegistrationService.php`, `Identity/Http/RegisterController.php`, `IndustryConfig/TenantConfigurator.php`, settings controllers, `IndustryConfig/AttributeValidator.php`, `Tenancy/Http/FileController.php`. Test `tests/Feature/{Registration,Settings}/*`.

**Interfaces — Consumes:** Tasks 2–5. **Produces:** `POST /api/v1/register`; `RegistrationService::register(RegistrationData $d): User` (one transaction: tenant, module snapshot, roles, owner); `TenantConfigurator::setModule(string $key, bool $on): void`; `GET|PATCH settings/business`, `GET|PUT settings/modules/{key}`, `GET|POST|PATCH settings/fields`, `GET|PUT settings/invoice`, `POST settings/logo|signature`; `AttributeValidator::validate(string $entity, array $values): array`.

- [x] Failing registration tests: success returns 201, signed in, status `trial`, 14-day end; GSTIN required when registered or composition and must match the state; duplicate email or mobile 422; the unique-key race (insert between check and save) returns 422 and leaves no tenant row; a later change to the industry pack does not alter this business.
- [x] Failing settings tests: switching off a module that another depends on gives 422 naming the dependent; switching on brings in its dependencies; hidden field leaves the config; a custom field appears in it; a required attribute missing fails validation; uploaded logo is re-encoded, a renamed `.php` file is refused, and another tenant cannot fetch it.
- [x] Implement; tests pass.

### Task 7: Roles, staff and audit

**Files:** Create `Access/*`, `Audit/{AuditLogger}.php`, `Audit/Models/{AuditLog,PlatformAuditLog}.php`. Test `tests/Feature/{Access,Audit}/*`.

**Interfaces — Produces:** permission keys `module.action` and `module.special`; middleware `permission:<key>` and `capability:<key>`; `PermissionChecker::allows(User $u, string $key): bool`; `AuditLogger::record(string $action, ?Model $entity, array $before = [], array $after = []): void`; CRUD `staff`, `roles`; `GET activity`, `GET login-history`.

- [x] Failing tests: the eight role templates exist per business; Cashier has `sales.create` and lacks `products.see_purchase_price`, `products.delete` and `reports.financial`; Owner role cannot be edited or deleted; last active Owner cannot be deactivated or demoted; staff cannot grant a permission they do not hold; permissions for modules that are off are not listed; deactivation ends sessions; plan user limit enforced; audit rows have no update or delete path; passwords never appear in audit data.
- [x] Implement; tests pass.

### Task 8: Platform administrator API

**Files:** Create `Platform/*`, guard `platform`, artisan command `platform:create-admin`. Test `tests/Feature/Platform/*`.

**Interfaces — Produces:** routes under `/api/v1/platform` with their own session cookie name; auth with TOTP; `overview`, `businesses` (list, show, activate, suspend, extend-trial, plan, modules), `plans`, `industries`, `modules`, `fields`, `audit`, `support-sessions`.

- [x] Failing tests: a business user gets 401 on every platform route and a platform admin gets 401 on every business route; suspend needs a reason; TOTP is mandatory when `APP_ENV=production`; a new industry plus a new field created through the API reaches a business registered afterwards; a support session is refused when the owner's switch is off, is read-only, ends after 60 minutes, and is written to both logs; business lists expose only profile, status, plan and counts.
- [x] Implement; tests pass.

### Task 9: Isolation suite

**Files:** Create `tests/Isolation/{IsolationCases.php,CrossTenantTest.php,RouteCoverageTest.php}`.

- [x] `IsolationCases::all(): array` maps route name → closure making the request as tenant A against B's record. The test expects 404, or a list containing none of B's ids.
- [x] `RouteCoverageTest` fails when any route in the `tenant` middleware group has no case. Prove it works: register a temporary route in the test and assert the check reports it.
- [x] Queue test: a job dispatched under A runs with A's context after the context was cleared.
- [x] Generate the OpenAPI document; test that every `/api/v1` route is in it.

### Task 10: Shared frontend package

**Files:** Create `frontend/` workspace, `packages/ui/src/{components,forms/DynamicForm.tsx,tables/DynamicColumns.tsx,api/client.ts,i18n/{en,ta}.json}`. Tests beside each file.

**Interfaces — Produces:** types `FieldDefinition`, `ColumnDefinition`, `EffectiveConfig` matching Task 5; `<DynamicForm fields onSubmit defaultValues readOnly>`; `<DynamicColumns columns rows>`; `createApiClient(baseURL): AxiosInstance` (cookies, CSRF, error normalising).

- [x] Before any screen: load the frontend-design skill and settle type, colour tokens and spacing, with a Tamil-capable typeface.
- [x] Failing tests: each of the seven field types renders and validates; required and hidden honoured; Tamil labels shown in Tamil; server errors attach to the right field; `en.json` and `ta.json` have identical keys.
- [x] Implement; Vitest and type check pass. (Not done: no lint tool was set up for the frontend.)

### Task 11: Business app

**Files:** Create `apps/tenant/src/{routes,screens/{register,login,home,settings/*},screenRegistry.ts,session.ts}`.

- [x] Failing tests: register step 2 requires a GSTIN only when registered or composition; menu shows only entries whose screen key is in `screenRegistry`; a 403 `tenant_suspended` shows the notice screen; no industry key appears in `frontend/` source.
- [x] Implement every screen in spec 9.1–9.3, responsive at 390, 820 and 1366 px.

### Task 12: Platform app

**Files:** Create `apps/platform/src/*`.

- [x] Failing tests: suspend dialog needs a reason; industry editor preview updates when a module is toggled; sign-in asks for the TOTP code.
- [x] Implement every screen in spec 9.4.

### Task 13: End to end, docs and acceptance

**Files:** Create `frontend/e2e/*.spec.ts`, `README.md`, `docs/{configuration.md,database.md}`, `scripts/dev.sh`.

- [x] Playwright, run in parallel workers: register the five main industries and check menu, form preview and bill columns against Task 5's values; cashier example; suspend mid-session; new industry created in the console and used by a new registration; full register-to-home run in Tamil on a 390 px screen.
- [x] Look at screenshots of every screen in both languages and fix what is wrong.
- [x] Run all suites. Check the seven "done when" points in spec section 13 one by one and report each.
