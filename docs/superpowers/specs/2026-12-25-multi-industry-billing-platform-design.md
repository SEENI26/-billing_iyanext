# Multi-Industry Billing Platform — Design (Platform Architecture + Phase 1)

Date: 2026-12-25 · Status: stack set by the owner (Laravel, React, MySQL); rest of the design not yet explicitly reviewed by the owner · Phase 1 and part 1 of Phase 2 built 2026-12-25 · Working name: "Iyanext Billing" (configurable, see Open calls)

This document covers two things:

1. The architecture every phase must follow (sections 1–7).
2. The detailed design of **Phase 1: Foundation** (sections 8–13).

Phases 2–6 each get their own short design before they are built. Section 14 records what is already decided for them so Phase 1 does not paint them into a corner.

---

## 1. Intent

Build one cloud billing and business-management platform that many independent Indian businesses sign up to. A business picks its industry at registration and gets an experience shaped for it: its own menu, product fields, bill columns and dashboard. A stationery shop, a solar dealer, an ice cream parlour and a bike spare-parts dealer all run on the same code and the same database, and none can ever see another's data.

**Why:** the existing product (Free GST Billing, v1.10.87) is a single-computer, offline, single-user app that stores books as files and has no logins. It cannot be sold as a subscription to many businesses, cannot have staff roles, and cannot talk to government systems. The new platform is what makes that possible.

**The existing app is a functional reference only.** Nothing of its structure or screen design carries over. What carries over: its feature list, and its GST rules as reference test cases (see section 14).

## 2. Goals, non-goals, anti-goals

**Goals**

- One codebase, one deployment, many industries. Industry behaviour comes from configuration data, not from `if industry == ...` in code.
- Tenant isolation enforced at three layers: database, API and authorisation.
- A platform administrator can add an industry, add fields, compose modules and switch modules on or off for a business without a code change or deployment.
- Staff roles with module-level and action-level permissions.
- Tamil and English throughout.
- Support hundreds to thousands of businesses.

**Non-goals for Phase 1** (they come in later phases): products, stock, purchases, billing, payments, GST calculation, PDF generation, E-Way Bill, reports, the Node.js real-time service, online payment collection for subscriptions, importing data from the old app.

**Anti-goals** (the product has failed if any of these is true, even if it "works")

- One business can read or change another business's data by any route.
- A business sees modules that are not relevant to it.
- Industry-specific conditions are scattered through the code.
- A locally produced document is presented as an official E-Way Bill, or any GST/E-Way response is faked outside a test environment.
- Seeded demo data appears in a real business's books.

## 3. Constraints

- **Stack is fixed by the owner** (decided 2026-12-25):
  - Frontend: React, TypeScript, Tailwind CSS, React Router, Axios, reusable components, responsive.
  - Backend: Laravel (PHP), REST API, Laravel authentication, RBAC, multi-tenant middleware. Laravel holds **all** core business logic.
  - Node.js: only for supporting services (real-time notifications over WebSocket, background event services). It must not duplicate Laravel logic.
  - Database: MySQL 8+, migrations and seeders, indexed tables, transactions.
  - Queues for background jobs (PDFs, notifications, integrations).
  - Separate frontend and backend structures. Secrets never reach the frontend.
- **MySQL has no row-level security.** Database-layer isolation must therefore come from schema design (section 5), not from a database policy feature.
- **This machine today:** PHP 8.5, Composer 2.11, Node 26 and npm are installed. MySQL is **not** installed; Redis is not installed; Docker Desktop is present but not running. MySQL 8 must be installed before any backend work. Tests must run against real MySQL, never SQLite, because the isolation design relies on MySQL foreign-key behaviour.
- Use the current stable Laravel release that supports PHP 8.5, and confirm package APIs against current documentation at build time rather than from memory.
- E-Way Bill generation requires a contract with a licensed GST provider (GSP). Only the owner can obtain this. Until credentials exist, that module can run against a provider's test system only.

## 4. Approaches considered for tenancy

| | Approach | Trade-off |
|---|---|---|
| **A (chosen)** | One shared database. Every business-owned table carries `tenant_id`. Enforced in schema, in the data layer and in authorisation. | Cheapest to run and migrate at thousands of tenants; platform-wide reporting is simple. Isolation depends on discipline, so it must be mechanically enforced and tested (section 5). |
| B | One database per business. | Strongest separation and easy per-business backup. But thousands of databases to migrate, pool and monitor; every deployment runs migrations thousands of times; platform reporting needs cross-database queries. |
| C | Shared by default, with the option to move a large business to its own database. | Most flexible, but roughly doubles the tenancy code now for a need that does not exist yet. |

**Chosen: A.** The owner asked for "multi-tenant middleware" and "thousands of independent businesses", which is the shared-database shape. Because every table carries `tenant_id` and every key includes it, a single business can still be exported, restored or moved later.

For the technology stack itself, two backends were proposed (TypeScript and Python FastAPI); the owner chose **Laravel + MySQL** instead. One consequence: the old app's GST rules are JavaScript, so they are rewritten in PHP, with the old app's test cases ported as the reference suite (section 14).

## 5. Tenant isolation (applies to every phase)

A **tenant** is one registered business.

### 5.1 Database layer

- Every business-owned table has `tenant_id BIGINT UNSIGNED NOT NULL` with a foreign key to `tenants`.
- Every business-owned table has a unique key on `(tenant_id, id)`.
- A child table references its parent with a **composite** foreign key `(tenant_id, parent_id) → parent(tenant_id, id)`. MySQL then refuses a row that points at another tenant's record, even if application code is wrong.
- Every business-level unique rule includes `tenant_id` (for example invoice numbers, product codes, role names).
- Every index on a business-owned table leads with `tenant_id`.
- The application's database user has data privileges only. Migrations run under a separate user.
- Primary keys are auto-increment `BIGINT`. Guessing another tenant's id is harmless because every lookup is tenant-scoped and returns 404.

### 5.2 Data-access layer (Laravel)

- A `BelongsToTenant` trait on every business-owned model adds a global scope (`tenant_id = current tenant`) and fills `tenant_id` on create.
- **Fail closed:** if a business-owned model is queried with no tenant in context, it throws. It never returns all rows.
- The tenant comes from the authenticated user's own record. It is never taken from a header, a URL, a subdomain or the request body.
- Route-model binding resolves through the scoped query, so another tenant's id yields 404.
- **Before sign-in there is no tenant yet.** Sign-in, password reset and email verification look a user up by email or mobile through one dedicated service in the Identity module, which returns only what authentication needs. Registration creates the tenant first and then sets it as the context. These are the only unscoped lookups outside the Platform module.
- Escaping the scope (`withoutTenantScope`, `forTenant($id)`) is otherwise allowed only inside the Platform module, where it writes an audit entry. An architecture test fails the build if these calls, or raw `DB::table()` on a business-owned table, appear anywhere else.
- Queue jobs carry the tenant id and restore the tenant context before running. Cache keys, file paths and (later) real-time channel names are prefixed with the tenant id.

### 5.3 Authorisation layer

- Middleware order on business routes: authenticate → resolve tenant → check tenant status (suspended tenants get a notice response only) → check module enabled → check permission (policy).
- Platform administrators are a separate table, a separate authentication guard and separate routes. A business user token can never reach a platform route and vice versa.

### 5.4 Proof

- An **isolation test suite** creates two tenants and, for every business route, acts as tenant A against tenant B's records, expecting 404 (or an empty list). A coverage test lists all registered business routes and fails if any route has no isolation case, so a new endpoint cannot ship untested.
- An architecture test asserts every table with `tenant_id` has the composite keys above and every such model uses the trait.

## 6. The configuration engine (applies to every phase)

This is the heart of the product. Four concepts, three of them plain data:

| Concept | Lives in | Who changes it | What it is |
|---|---|---|---|
| **Capability** | Code (a registry, synced to a table on deploy) | Developers | A switch for behaviour that exists in code, e.g. `serial_tracking`, `batch_expiry`, `pos_counter`, `eway_bill`. |
| **Module** | Database | Platform admin | A named bundle: capabilities it switches on, fields it adds, menu entries, bill columns it offers, dashboard widgets it offers, permissions it defines, and modules it depends on. |
| **Industry** | Database | Platform admin | A named pack: which modules are on by default and which are optional, the default bill-column layout per document type, and the default dashboard layout. |
| **Field definition** | Database | Platform admin (platform-wide) or business owner (own custom fields) | An extra attribute on an entity (product, customer, supplier, document, document line): key, English and Tamil labels, type (text, number, decimal, date, yes/no, single choice, multiple choice), choices, validation rules, unit, searchable, show-in-list, order. Belongs to a module, so enabling the module brings its fields. |

**An honest limit:** a platform admin can create industries and fields, and can compose new modules out of existing capabilities plus new fields, entirely in the admin screens. Genuinely new *behaviour* (for example a new government integration) is a new capability and needs a developer. The admin can then switch it on per industry or per business without a deployment.

**Effective configuration** for a business = modules enabled for the business ∩ modules allowed by its plan ∩ modules globally active. From that the server derives: enabled capabilities, menu, fields per entity (after the business's own hide/rename/required overrides), bill columns per document type, and dashboard widgets. It is then filtered by the signed-in user's permissions.

- One endpoint, `GET /api/v1/tenant/config`, returns the effective configuration. The React app renders menus, forms, tables and bill layouts from it. **Frontend code never names an industry.**
- Backend code checks capabilities (`$tenant->can('serial_tracking')`), never industries. An architecture test fails the build if an industry key appears in a conditional outside seeders and tests.
- Menu entries reference a *screen key*. The frontend has a registry of the screens that exist in this build; the menu omits entries whose screen does not exist yet. So Phase 1 never shows a dead link.
- The effective configuration is cached per tenant with a version number and invalidated on any change.
- **Snapshot on registration:** choosing an industry copies its defaults into the business's own module settings. Later edits to the industry pack do not silently change existing businesses; the platform admin can push a change to chosen businesses deliberately.
- **Extra field values** are stored in a JSON `attributes` column on the entity and validated server-side against the field definitions on every write. Fields marked searchable are also written to a side index table (`entity type, entity id, field key, text value, numeric value`), since MySQL cannot index arbitrary JSON paths without a schema change. (Used from Phase 2.)

## 7. System shape and repository layout

```
React app (business)  ─┐
React app (platform)  ─┼─ HTTPS / REST ─► Laravel API ─► MySQL 8
                       │                      │
                       │                      ├─► Queue workers (emails, PDFs, integrations)
                       │                      └─► Redis pub/sub ─► Node.js real-time service ─► WebSocket ─► browsers
```

```
backend/     Laravel API
  app/Modules/<Name>/   Models, Http (Controllers, Requests, Resources), Services, Policies,
                        routes.php, database/migrations, database/seeders, tests
frontend/    npm workspace
  apps/tenant/      the business application
  apps/platform/    the platform administrator console (a separate bundle, never shipped to businesses)
  packages/ui/      shared components, form renderer, API client, i18n
realtime/    Node.js service (created in the phase that first needs it; empty until then)
docs/        design documents, API and configuration documentation
```

- Backend modules in Phase 1: `Tenancy`, `Identity`, `Access`, `IndustryConfig`, `Platform`, `Audit`. Plain folders with one service provider each; no modules package.
- A module may call another module only through its service classes, not its models. An architecture test enforces this.
- API is versioned under `/api/v1`. Errors use one JSON shape: `{ message, code, errors: { field: [messages] } }`.
- API documentation is OpenAPI, generated from the code and published at a docs route in non-production environments.
- Queues: Redis in production. The database queue driver is acceptable for local development.
- Money is `DECIMAL` in MySQL and is calculated with arbitrary-precision arithmetic (bcmath), never floats.

**Node.js real-time service (designed now, built later).** Laravel publishes events to Redis. The Node service (Socket.IO) pushes them to browsers. A browser connects with a short-lived signed token issued by Laravel; rooms are named by tenant id and user id. The Node service has no database access and no business logic.

## 8. Phase 1 — scope

Delivered and working at the end of Phase 1:

1. Business registration with industry selection.
2. Sign-in, sign-out, password reset, email verification, session management.
3. The configuration engine: capabilities, modules, industries, field definitions, effective configuration, with the full module and industry catalogue seeded.
4. Business settings: profile, modules on/off, field overrides and custom fields, invoice configuration, language.
5. Users and roles: staff accounts, role templates, custom roles, permission matrix, activity log, login history.
6. Platform administrator console: businesses, plans, industries, modules, fields, audit log, authorised support access.
7. The isolation, architecture and end-to-end test suites.
8. English and Tamil.

## 9. Phase 1 — what people see

### 9.1 Registering a business

A three-step form, usable on a phone:

```
Step 1  Your business      Business name · Owner name · Mobile · Email · Password
Step 2  Where and what     Address · State · District · PIN code
                           Industry  [ cards: Grocery, Supermarket, Stationery, Solar, Ice cream, ... ]
                           GST status ( Registered / Composition / Unregistered ) · GSTIN
Step 3  Preferences        Logo · Financial year start · Language ( English / தமிழ் )
                           Invoice numbering (prefix, starting number, reset each year) · Paper (A4 / 80 mm / 58 mm)
                           Prices include tax? ( yes / no )
        [ Create my business ]
```

- Picking an industry shows a one-line summary of what it switches on (for example "Serial numbers, warranty, installation, project quotations").
- GSTIN is required only when registered or composition. It is validated for format, check digit, and that its first two digits match the chosen state.
- On submit the business is created in **trial** status and the owner lands in the app immediately. Email verification is requested but does not block use; a banner reminds until done. (A platform setting can make it mandatory.)
- Trial length is a platform setting, default 14 days.

### 9.2 Inside the app after sign-up

Phase 1 has no product or billing screens, so the business sees:

- **Home:** "Your setup" — the modules that are on, a live preview of the product form for this industry (the same renderer Phase 2 will use for the real form), and a preview of the bill columns for each document type.
- **Settings → Business:** everything from registration, editable.
- **Settings → Modules:** switches for each module available to the business, grouped, each showing what it adds. Turning a module off hides it; nothing is deleted.
- **Settings → Fields:** for each entity, the fields in use. Hide, rename or make required; add the business's own custom fields.
- **Settings → Invoice:** numbering, columns per document type (order, show/hide), terms, footer, signature image, payment details, tax presentation.
- **Settings → Users & roles:** staff list, add staff, roles, permission matrix.
- **Settings → Activity:** who did what, and login history.

### 9.3 Users and roles

- The owner adds staff with name, mobile and/or email, a role and a temporary password that must be changed at first sign-in.
- Role templates created with every business: Owner, Administrator, Manager, Cashier, Billing Operator, Inventory Manager, Accountant, Salesperson. All except Owner can be edited, copied or deleted. Custom roles can be added.
- The permission matrix is modules × actions (view, create, edit, delete, approve), plus named special permissions that modules define (for example: authorise discount above limit, see purchase price, approve stock adjustment, approve purchase, see financial reports, cancel invoice).
- Only permissions for modules that are on for the business are shown.
- Example that must hold with the default templates: a Cashier can create invoices, and cannot see purchase prices, delete products or open financial reports.
- The Owner role cannot be deleted or reduced, and a business always has at least one active Owner.

### 9.4 Platform administrator console

A separate application with its own sign-in (two-step verification with an authenticator app is required in production).

- **Overview:** total, active, trial and suspended businesses; sign-ups over time; businesses per industry.
- **Businesses:** search and filter; open one to see its profile, plan, status, modules and users count. Actions: activate, suspend (with reason), extend trial, change plan, switch modules on or off.
- **Plans:** name, trial days, which modules a plan includes, user limit. Plans are assigned by hand in Phase 1.
- **Industries / Modules / Fields:** full create and edit, as described in section 6, including a preview of the resulting product form and bill columns.
- **Audit log:** every platform and business action, filterable.
- **Support access:** a platform admin may open a business's data only if that business's owner has switched on "Allow support access" (off by default). Each session needs a written reason, is read-only, expires after 60 minutes, and is recorded in both the platform log and the business's own activity log.

Platform admins never see business data in lists beyond profile, status, plan and counts.

## 10. Phase 1 — data model

Platform-level tables (no `tenant_id`):

- `platform_admins`, `platform_settings`
- `plans`, `plan_modules`
- `capabilities` (synced from code), `modules`, `module_capabilities`, `module_dependencies`, `module_permissions`
- `industries`, `industry_modules` (default on / optional), `industry_document_layouts`, `industry_dashboard_layouts`
- `field_definitions` (platform-defined fields only)
- `platform_audit_logs` (platform admin actions; append-only)
- `menu_entries` (module, screen key, labels, group, order)
- `states` (name, GST state code), `districts`

Business-level tables (all follow section 5.1):

- `tenants` — public code, names, owner contact, address, state, district, PIN, industry, GST status, GSTIN, logo path, financial year start, language, plan, status (trial / active / suspended / cancelled), trial end, support-access flag
- `tenant_modules` (enabled, set by: industry default / owner / platform)
- `tenant_field_overrides` (hidden, label, required, order)
- `tenant_custom_fields` (a business's own fields; same shape as `field_definitions`, kept separate so no business-owned table ever has an empty `tenant_id`)
- `tenant_settings` (group, key, JSON value) — invoice configuration and similar
- `users` (one business each), `roles`, `role_permissions`, `user_roles`
- `login_events` (success/failure, IP, device), `sessions` / access tokens
- `audit_logs` (append-only: actor, action, entity, before/after, IP). A platform admin's action on a business is written here and in `platform_audit_logs`.
- `support_sessions`

## 11. Phase 1 — seeded catalogue

Seeders load **configuration**, never business records. Demo businesses exist only in the local and test seeders.

**Modules** (each with its capabilities, fields, permissions and menu entries):

- Core, always on: Products, Stock, Customers, Suppliers, Purchases, Sales & Billing, Payments, Reports, Users & Roles, Settings.
- Optional: Barcode; Batch & Expiry; Serial Numbers; Warranty; Variants (size, flavour, colour); Pack & Piece Units; Wholesale & Retail Pricing (price tiers); Weight-based Sale; Counter POS; Thermal Receipts; Combos; Add-ons & Toppings; Wastage; Ingredients; Vehicle Compatibility; Part Numbers (OEM / aftermarket); Technical Specifications; Installation & Service; Project Quotations; Customer Credit; Stock Transfer & Locations; Medicine Details; E-Way Bill; E-Invoice (reserved).

**Industries**, with full packs for the five the owner specified:

- **Grocery / Supermarket:** Barcode, Weight-based Sale, Batch & Expiry, Counter POS, Thermal Receipts, Customer Credit. Bill columns: Product, Barcode, Quantity, MRP, Discount, GST, Amount.
- **Stationery:** Barcode, Pack & Piece Units, Wholesale & Retail Pricing, Variants, Customer Credit.
- **Solar / Electrical dealer:** Technical Specifications (wattage, capacity, model, manufacturer), Serial Numbers, Warranty, Installation & Service, Project Quotations, E-Way Bill (optional). Bill columns: Product, Model, Capacity, Serial Number, Quantity, Rate, GST, Amount.
- **Ice cream shop:** Variants (flavour, size), Add-ons & Toppings, Combos, Counter POS, Thermal Receipts, Wastage; Ingredients and Batch & Expiry optional.
- **Bike spare parts:** Vehicle Compatibility (manufacturer, model), Part Numbers, Barcode, Warranty, Serial Numbers (optional). Bill columns: Part Number, Brand, Compatible Vehicle, Quantity, Rate, GST, Amount.

Simpler packs composed from the same modules for: General Retail, Automobile Accessories, Mobile & Electronics, Medical Shop, Wholesale & Distribution, Warehouse, Hardware & Electrical, Clothing & Textile, Furniture, and **Custom** (core modules only; the owner picks the rest).

## 12. Phase 1 — security

- Authentication with Laravel Sanctum. The two React apps use Sanctum's cookie-based mode (http-only cookie, CSRF protected), so no token is stored where page scripts can read it. Sanctum API tokens are issued for non-browser clients (future mobile app, integrations).
- Sign-in with email **or** mobile number plus password. Both are unique across the platform. Mobile one-time-password sign-in is designed as a pluggable driver but not switched on in Phase 1 (it needs an SMS provider and DLT registration).
- Passwords hashed with the framework's current default. Minimum length and breached-password check.
- Rate limits on sign-in, registration, password reset and verification. Lockout after repeated failures, recorded in login history.
- Users can see and revoke their own sessions; owners can revoke a staff member's sessions; deactivating a user ends all their sessions at once.
- All input validated on the server with request classes; the frontend validates the same rules for speed, but the server is the authority.
- Only parameterised queries. Output escaped by React; a content-security-policy header on both apps.
- CORS limited to the two frontend origins.
- Logo and signature uploads: type and size checked, image re-encoded, stored on a private disk under a tenant-prefixed path, served only through an authorised route.
- Secrets only in server environment configuration. Columns that will hold third-party credentials use encrypted casts.
- Audit log is append-only: no update or delete path exists in the application.

## 13. Phase 1 — frontend, testing and acceptance

**Frontend**

- React + TypeScript + Vite, Tailwind CSS, React Router, Axios.
- State: TanStack Query for server data, a small Zustand store for session and interface state.
- Forms: React Hook Form with schema validation. A **dynamic form renderer** and **dynamic table/column renderer** driven by field definitions are built in `packages/ui`; Phase 2 reuses them for real product forms and bills.
- Own component set on accessible headless primitives, styled with Tailwind; keyboard reachable; colour contrast to WCAG AA.
- i18next with English and Tamil. Field and module labels come from the server in both languages.
- Responsive: desktop, tablet, phone.
- The look of the screens is a fresh design, not derived from the old app.

**Testing**

- Backend: Pest feature tests per endpoint; the isolation suite and architecture tests from section 5.4 and 6; unit tests for GSTIN validation and effective-configuration resolution.
- Frontend: Vitest and Testing Library for the renderers and forms.
- End to end (Playwright): register one business in each of the five main industries and assert the menu, product-form preview and bill columns differ as specified; cashier-permission example from 9.3; suspend a business and confirm access stops.

**Phase 1 is done when**

1. A new business can register, pick any seeded industry and land in a working app in one sitting.
2. The five main industries each show their own modules, fields and bill columns, with no industry name in frontend code and no industry conditional in backend code.
3. A platform admin creates a brand-new industry and a new field in the console, and a business registered afterwards gets them, with no deployment.
4. The isolation suite covers every business route and passes.
5. The cashier example holds.
6. Every screen works in English and Tamil.
7. API documentation is generated and matches the routes.

## 14. Later phases — what is already decided

- **Phase 2 (common modules):** one document engine for all sales and purchase document types, with extra line fields from the configuration engine. Document numbering uses a per-tenant, per-series counter row locked inside the saving transaction. Stock is a ledger of movements; current stock is derived. Split payments on one invoice. An importer for the old app's backup file.
- **Phase 3 (industry modules):** behaviour for each capability (serial tracking, batches, variants, compatibility lookup, POS counter, combos, wastage and so on).
- **Phase 4 (GST and compliance):** the GST engine in PHP, with the old app's test cases (about 80 rule sets, MIT licensed, notice retained) ported as the reference suite. E-Way Bill through a provider interface with one driver per GSP; test and live environments kept separate per business; credentials encrypted; a unique key per submission so a retry never creates a duplicate; on a timeout the status is queried before any resubmission; every request and reply logged; states draft → submitted → generated / failed / cancelled. With no provider connected the module says "not connected" and never produces a number. E-invoice (IRN) reuses the same provider interface. Also carried over from the old app: GSTR-1 and GSTR-3B files, GSTR-2B matching, locking a filed period.
- **Phase 5 (reports):** dashboards and reports, exports to Excel, PDF and CSV; expenses and cash book from the old app. The Node.js real-time service is first needed here or in Phase 2 for notifications.
- **Phase 6:** performance, security and acceptance testing, production deployment. Production needs a VPS or cloud server, not shared hosting, because queue workers, Redis and the Node service are long-running processes.
- **Dropped from the old app:** income-tax computation and reading bills from photos.

## 15. Open calls (made by the designer, for the owner to confirm or change)

1. **One login belongs to one business.** An owner with a second business registers it with a different email or mobile. A "switch business" link between accounts can be added later without changing this model.
2. **Sign-in is email or mobile plus password.** Mobile OTP is deferred until an SMS provider is chosen.
3. **Browser sign-in uses secure cookies rather than a token held in the browser.** Tokens are available for non-browser clients.
4. **Trial: 14 days, plans assigned by hand.** No online subscription payment in Phase 1.
5. **Working product name "Iyanext Billing"**, taken from the project folder. It is one configuration value.
6. **Support access is off by default** and needs the business owner to switch it on.
7. **Platform admins need an authenticator app** in production.
8. **Email verification does not block first use.**

## 16. Left to the builder

- Exact Laravel and package versions (current stable, verified against documentation).
- Exact column lists, index names and migration ordering.
- Visual design of screens and the component set, within section 13.
- The source for the districts list. If no reliable dataset is at hand, district is free text with suggestions.
- How MySQL is installed locally (Homebrew or Docker Desktop).
