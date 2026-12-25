# Super Admin Provisioning — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Super Admin sets up a business completely, activates it, and only then can its owner sign in and use exactly the modules it was given.

**Architecture:** The present tenant, module, role and audit code is extended. People move from "belongs to one business" to memberships. A new `Subscription` module owns dates and limits, a new `Provisioning` module owns set-up and life cycle, and both the console and public sign-up go through it. `BusinessAccess` is the only judge of whether a business may be used.

**Tech Stack:** PHP 8.5, Laravel 13, Sanctum cookies, Pest, MySQL 8.4; React 19, TypeScript, Vite, Tailwind 4, TanStack Query, Vitest, Playwright. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-25-super-admin-provisioning-design.md`

## Global Constraints

- Business tables: `TenantTable::columns()` / `references()`; a person is referenced with `TenantTable::referencesMember()`. Models use `BelongsToTenant`. Scope escapes only in `Platform/`, `Identity/IdentityLookup.php`, `Identity/UnscopedUserProvider.php`.
- Every route with the `tenant` middleware has an `IsolationCases` entry. Every route is documented by Scramble; `docs/openapi.json` and the database docs are regenerated.
- No industry key in application code. All business-app text in English and Tamil.
- Errors: `{message, code, errors}`. Access codes: `business_not_active`, `tenant_suspended`, `business_archived`, `subscription_not_started`, `trial_ended`, `subscription_expired`. Limit codes: `user_limit_reached`, `product_limit_reached`, `customer_limit_reached`, `storage_limit_reached`.
- No password or invitation token is stored readable, returned by an API, logged in the audit log or put on a queue.
- Turning a module off changes `tenant_modules.enabled` and nothing else.
- Existing migrations are not edited. New ones are `2026_12_27_*` and carry existing data over.

## Review Focus

1. The same invitation link is opened in two tabs and accepted twice at once: one membership, second answer "used". (Task 4)
2. A person works in two businesses and one is suspended: they keep working in the other, without signing in again. (Task 3)
3. A subscription ends "today": the last day still works in the business's time zone, although the server's clock is UTC. (Task 2)
4. Two managers each add the last allowed user at the same moment: one is refused. (Task 2)
5. A Super Admin switches off Products while Stock still needs it: refused, both named, nothing half-saved. (Task 5)

## File Structure

```
backend/app/Modules/
  Identity/      Models/{Membership,Invitation}, MemberScope, InvitationService, InvitationMail,
                 Http/{BusinessChoiceController,InvitationController(public),StaffInvitationController}
  Subscription/  Models/{Subscription,SubscriptionLimit}, Limit, LimitGuard, SubscriptionService
  Tenancy/       BusinessAccess, BusinessProfile, Currency
  Provisioning/  Provisioner (set-up), Lifecycle (submit, activate, suspend, archive, restore), RoleSetup
  Platform/      PlatformSettings, Http/{BusinessSetupController,BusinessUserController,PlatformSettingsController,AdminSessionController},
                 Console/BackupDatabaseCommand
  Access/        OwnRecords
frontend/apps/platform/src/screens/  BusinessWizard + steps, BusinessDetail parts, Settings
frontend/apps/tenant/src/            ChooseBusiness, Invitation, staff invitations
```

## Tasks

Each task: write the named tests, see them fail, build, run `scripts/test-summary.sh --processes=4`, commit by path.

### Task 1: Memberships

**Files:** migration `2026_12_27_000001_create_memberships`; `Membership`, `MemberScope`, `User`, `IdentityLookup`, `UnscopedUserProvider`, `ResolveTenant`, `LoginRecorder`, `PasswordController`, `VerifyEmailController`, `StaffService`, `StaffController`; `tests/Pest.php`; `tests/Feature/Auth/MembershipTest.php`.

**Produces:** `IdentityLookup::businessesOf(User): Collection<Tenant>` (active memberships), `asMember(User, Closure): mixed`; `User::$is_active` read from the membership; `TenantTable::referencesMember(Blueprint, string $column, bool $nullable = false, bool $cascade = false)`; test helper `tenantOf(User): Tenant`.

- [ ] Tests: a person in A only is not found, saved or named as staff in B; MySQL refuses a role or stock row naming a non-member (1452); the migration keeps an existing user, role and movement; `login_id` signs in.

### Task 2: Status, subscriptions and limits

**Files:** migration `2026_12_27_000002_create_subscriptions`; `Subscription/*`, `BusinessAccess`, `TenantStatus`, `EnsureTenantActive`, `ConfigResolver`, `Today`, `ProductService`, `PartyService`, `ProductImageController`, `BusinessImageController`, `ImportService`, `ProcessImport`; `tests/Feature/Subscription/{AccessTest,LimitTest}.php`, `tests/Concurrency/LimitRaceTest.php`.

**Produces:** `BusinessAccess::problem(Tenant): ?ApiProblem`, `::state(Tenant): string` (`draft|pending|suspended|archived|not_started|trial|active|trial_ended|expired`); `SubscriptionService::current(Tenant): ?Subscription`, `set(Tenant, array): Subscription`, `renew(Tenant, array): Subscription`; `LimitGuard::mustAllow(Limit, int $adding = 1): void`, `usage(): array`.

- [ ] Tests: the last day works at 23:59 in Asia/Kolkata and stops at 00:00; each status gives its code on a direct API call; each limit refuses the one past it and changes nothing existing; lowering a limit blocks only additions; two people cannot take the last place.

### Task 3: Sign-in and choosing a business

**Files:** `LoginController`, `BusinessChoiceController`, `UserPayload`, routes; `tests/Feature/Auth/ChooseBusinessTest.php`.

- [ ] Tests: one business is chosen without asking; two give 409 `choose_business` until one is picked; a business they are not in answers 404; removal from the chosen business takes effect on the next request; sign-in to only-suspended businesses is refused with the reason; a second usable business keeps working.

### Task 4: Invitations

**Files:** migration `2026_12_27_000003_create_invitations`; `Invitation`, `InvitationService`, `InvitationMail`, `InvitationController`, `StaffInvitationController`, `PlatformSettings`; `tests/Feature/Identity/InvitationTest.php`.

**Produces:** `InvitationService::prepareOwner(array): Invitation`, `invite(Role, array): Invitation`, `send(Invitation): bool`, `revoke(Invitation): void`, `accept(string $token, string $password): User`.

- [ ] Tests: only a hash is stored; works once; refused when expired, revoked or replaced; new person sets a password; existing person needs their own password; counts against the user limit; the token is in no log, response or queue.

### Task 5: Modules and catalogue

**Files:** `database/catalogue/*.php`, `CatalogueSeeder`, migration `2026_12_27_000004_extend_catalogue`; `TenantConfigurator::assign(list<string> $keys): void`, `ModuleSettingsController`, `ProductListController`; `tests/Feature/Config/ModuleAssignmentTest.php`.

- [ ] Tests: missing need refused and both named; unknown, inactive or out-of-plan module refused; removed module blocks its API and its records return with it; owner has no way to change modules; an installed catalogue is upgraded.

### Task 6: Provisioning, life cycle and public sign-up

**Files:** `Provisioning/*`, `BusinessProfile`, `RegistrationService`, `RegisterController`; console controllers and routes; `tests/Feature/Platform/ProvisioningTest.php`, `tests/Feature/AcceptanceTest.php`.

- [ ] Tests: the 14 acceptance checks of the brief, one test each, named after it.

### Task 7: Roles with own records only

- [ ] `roles.data_access`, `customers.created_by`, `suppliers.created_by`, `OwnRecords::limit(Builder, User): Builder`. Tests: another person's customer answers 404 and is not listed.

### Task 8: Platform settings, administrator sessions, backups

- [ ] Tests: each setting changes what it says; closing sign-up refuses `register`; a backup restores into an empty database; only 14 are kept.

### Task 9: Console screens (brief's screens 1 to 15)

- [ ] Wizard with progress and saved steps, module grid with needs, activation checklist, list with filters, detail with users, history and life cycle, settings. Vitest for the needs logic and the wizard's steps.

### Task 10: Business app

- [ ] Business selector and switch, invitation page, sign-up without password, read-only modules, staff invitations, role data access, currency and time zone. English and Tamil.

### Task 11: Browser tests, documents, review

- [ ] Playwright: create, activate, accept, work, remove module, suspend. README, `docs/openapi.json`, database docs. Whole-branch review, then tell the session waiting to build selling.
