# Dashboard, Sales & Billing and Business Setup: separating the business app — design

- **Date:** 2026-12-25
- **Status:** approach and design approved by the owner on 2026-12-25 ("restructure first"). Builds on branch `super-admin-provisioning` after the light look merge (d7b0f0d).
- **Builds on:** [the platform design](2026-12-25-multi-industry-billing-platform-design.md), [the Phase 2 design](2026-12-25-phase-2-common-modules-design.md) and [the modern look](2026-12-25-modern-look-design.md). Their rules on tenant isolation, modules, permissions, money and language apply unchanged.

## 1. Intent

The first page a person sees after signing in is today a setup checklist ("Your setup": the bill preview, the product form, the modules switched on). A running business does not need that every morning. The owner wants three clearly separated experiences:

1. **Dashboard**: the first page, with the business's own figures and what needs attention.
2. **Sales & Billing**: the documents a business issues, as a group of its own in the menu.
3. **Business Setup**: everything about configuring the business, in one place under Administration, including what the setup checklist shows today.

**Why now.** The selling work (branch `selling-calculator-and-pdf`, Phase 2 part 2) is about to land. When it does, the app will have real daily work and a home page that still talks about setup. Restructuring now gives it a home.

## 2. Scope

**In this project**

- A Dashboard page at `/`, with one server endpoint that computes its figures from the business's tables.
- The menu reorganised into collapsible groups built from the server menu, in the owner's order, with Administration last.
- A Business Setup landing page (the present setup checklist, moved) and the five missing settings pages: Document templates, Industry configuration, Language, Tax & GST, Payment settings. Where the data behind a page does not exist yet, the page is honest about it (see section 6).
- Breadcrumbs on pages below a group.
- Empty, loading and error states for every new piece. English and Tamil for every new word.

**Not in this project**

- **Sales & Billing screens and endpoints.** They are the selling plan's work (`docs/superpowers/plans/2026-12-25-phase-2-part-2-selling.md`). This project leaves them a group in the menu and cards on the dashboard that fill in when they exist. Nothing about invoices, quotations or receipts is written twice.
- **Purchases, Goods received, Reports (sales, purchase, inventory, GST, P&L, payment).** Phase 2 part 3 and Phase 5. Their groups appear by themselves when those modules are marked built, because the menu already hides modules that are not.
- **Charts over sales and purchases** beyond the one sales chart described below; they need data this branch does not have. The dashboard endpoint is shaped so they can be added without changing the page's structure.
- Automatic reminders, exports, new industry behaviour.

**This project fails, even if the screens work, if:** a figure on the dashboard is shown to someone without the permission that gates it; a figure comes from any table but the signed-in business's; the setup checklist content is lost or duplicated; a menu entry appears for a module that is not on; or the page takes more than one server round trip for its figures.

## 3. Approaches considered

**A. Restructure first; selling, purchases and reports land later from their own plans (chosen).** Dashboard over the data that exists, menu groups, Business Setup, missing settings pages. Days of work. Sales cards show an empty state until the selling branch lands, then light up because they read the same endpoint.

**B. One project including Purchases and Reports.** Everything the owner's note lists, built now. Weeks of work, most of it new modules with their own ledgers and tax rules, and it would collide with the selling branch's tables (party ledger, payments). Rejected by the owner in favour of A.

**C. Dashboard only, menu untouched.** Cheapest, but leaves the setup checklist with no home and the menu flat. Rejected: the owner's goal is the separation.

## 4. The server

### 4.1 One dashboard endpoint

`GET /api/v1/dashboard` in a new module `backend/app/Modules/Dashboard` (routes, `DashboardController`, `DashboardFigures`). Middleware `tenant` and the ordinary authenticated guard; no single permission, because the answer is filtered per figure.

The answer:

```json
{
  "as_of": "2026-12-25T09:12:00+05:30",
  "figures": { "stock_value": "182340.00", "low_stock": 4, "stock_out": 1, "to_approve": 2, "total_customers": 58, "total_suppliers": 7,
               "today_sales": null, "month_sales": null, "outstanding": null, "gross_profit": null },
  "series": { "sales_daily": null },
  "lists":  { "low_stock": [ {"id": 12, "name": "…", "quantity": "2.000", "min_stock": "5.000", "unit": "pcs"} ],
              "recent_activity": [ {"id": 901, "at": "…", "who": "…", "what": "…", "subject": "…"} ],
              "recent_documents": null, "recent_payments": null, "pending_approvals": [ … ] }
}
```

Rules:

- **A key is present only when the person may see it.** Each figure, series and list is tied to the permission the catalogue gives its widget (`stock.view`, `customers.view`, `sales.view`, `payments.view`, `reports.financial` …). Anything the person may not see is left out of the JSON entirely, not sent as null.
- **A key is `null` when its module is on but nothing can compute it yet** (the selling tables are not on this branch). The client shows an empty state for null and hides the card when the key is absent. When the selling branch lands, `DashboardFigures` gains the sales queries and the client changes nothing.
- Money as strings with two decimals, quantities with three, as everywhere else. No floats.
- All queries go through tenant-scoped models (`BelongsToTenant`); no `DB::table()`. `IsolationCases` gets an entry for the route.
- Which widgets appear is still decided by `ConfigResolver::widgets()` (standard widgets plus the business's chosen extras). The endpoint computes only widgets in that list, so a business that switched a widget off costs nothing for it.
- The answer is not cached in Phase 1 of this project; the queries are counts and sums over indexed, tenant-scoped tables. If a figure proves slow, cache it per tenant for one minute, never longer.

### 4.2 Nothing else changes on the server

Settings pages that already have endpoints (`/business`, `/invoice`, `/fields`, `/modules`, `/staff`, `/activity`) keep them. The five new settings pages read what exists today (see section 6); none of them needs a new table.

## 5. The menu

The server menu already gives each entry a group: `stock`, `people`, `buy`, `sell`, `manage`, `service`, `settings`, plus `sort_order`. The client arranges those groups in this order and under these names:

| Server group | Shown as | Notes |
|---|---|---|
| (fixed) | Dashboard | always first, not a group |
| `sell` | Sales & Billing | Sales & Billing, Quotations, Sales orders, Payments, Counter billing, System builder… |
| `stock` | Inventory | Products, Stock, Stock transfer, Combos… |
| `buy` | Purchases | Purchases (appears when built) |
| `people` | People | Customers, Suppliers |
| `manage` | Reports | Reports, Accounts, GST reports, E-Way Bills (appear when built) |
| `service` | Services | Installations, Site surveys, Warranty, AMC, Repairs (industry modules) |
| `settings` | Administration | Users & roles, Business, Modules, Fields, Invoice, Activity, plus the new pages |

Group names come from the existing `group_<name>` texts in `en.json` / `ta.json`; the builder renames those texts rather than adding a second set. A group with no visible entry is not drawn. Industry modules keep the group the catalogue gives them (a solar System builder sits under Sales & Billing, Installations under Services), so "industry modules only when assigned" holds by construction.

**Collapsible.** Each group header is a button that opens or closes the group; the state is kept in `localStorage` per group. The group holding the current page is always open. On a phone the drawer keeps the same groups. The phone bottom bar keeps its present behaviour (Home plus the first three work entries).

**Administration** sits last, separated by a rule as today, and its first link is the Business Setup landing page. While the business's setup is incomplete (the email unconfirmed, or no products, or fewer modules on than the industry recommends), the Administration header carries a small dot and the landing page lists what is left. The dot uses the existing "Reminders" logic from the Shell; no new server call.

**Breadcrumbs.** Pages below a group show `Group › Page` (and `› Record` inside a record) above the title, using the group names above. Built as one shared `Crumbs` component in `packages/ui`; the `PageTitle` component gains an optional `crumbs` prop so screens pass them in one place.

## 6. The screens

### 6.1 Dashboard (`/`)

Shown to everyone who can sign in; each piece appears only when its key is in the answer.

```
Good morning, Kavitha                               Thursday 25 December 2026
[ Today's sales ] [ This month ] [ Outstanding ] [ Stock value ] [ Low stock 4 ] [ Customers 58 ]
┌ Sales, last 30 days ──────────────── day | week | month ┐  ┌ Needs attention ─────────────┐
│ (bars)                                                  │  │ 2 stock corrections to approve│
│ "No sales recorded yet" when null                       │  │ Low stock: Inverter 5kW (2/5) │
└──────────────────────────────────────────────────────── ┘  │ …                             │
┌ Recent documents ───────┐ ┌ Recent payments ─────────┐     └───────────────────────────────┘
│ empty state until built │ │ empty state until built  │     ┌ Recent activity ──────────────┐
└─────────────────────────┘ └──────────────────────────┘     │ who did what, when            │
┌ Solar: Open quotations │ Pending installations ┐           └───────────────────────────────┘
```

- **Figure cards** use the existing `Stat` component; each links to the screen behind it (`/stock?status=low`, `/customers`, …). Tone follows the value as the present stock cards do (bad when something is out, warn when low, good otherwise).
- **Quick actions** (add product, customer, supplier, correct stock) stay, under the cards, filtered by permission as today.
- **Industry widgets** (open quotations, pending installations, expiring soon, top flavours, wastage this month) are drawn from the `widgets` list in config; each is a card whose key the endpoint fills when its module is built, and a null empty state otherwise. They sit in their own row only when at least one is present.
- **Empty states** say what will fill them ("Sales figures appear here once you issue your first bill") and link to the action when the person may take it. Loading uses the shared `Loading`; a failed request shows `LoadError` with retry for the whole page, not per card.
- The greeting and date stay as today.

### 6.2 Business Setup (`/settings`)

The landing page of Administration. It is the present "Your setup" section moved whole: the email-confirmation notice, the bill preview with its document-type tabs, the product form preview, the modules switched on, each with its "Change…" link. Above them, a short checklist of what is left to set up, computed on the client from config and `me` (email confirmed, business details filled, at least one product, GST details when registered). Nothing on this page is new behaviour; it is a move.

### 6.3 Settings pages

Existing pages keep their routes and content: Business (`/settings/business`), Invoice (`/settings/invoice`), Fields (`/settings/fields`), Modules (`/settings/modules`), Users & roles (`/settings/users`), Activity (`/settings/activity`).

New pages, each registered in `screenRegistry` and added to the catalogue's `settings` menu entries so the server decides who sees them (permission `settings.view`, edit with `settings.edit`):

| Page | Route | What it shows now | Backed by |
|---|---|---|---|
| Document templates | `/settings/templates` | The bill preview per document type (the same preview the landing page shows), paper size and language of printing when the selling branch lands. Until then it shows the preview and says printing settings arrive with billing. | `/invoice` (existing) |
| Industry configuration | `/settings/industry` | The business's industry, its recommended modules and bill columns, read-only, with a note that the industry is changed from the Iyanext console. | config + `/about` |
| Language | `/settings/language` | The business's default language for new users and printed documents. | `/business` (existing `language` field if present; otherwise this page holds the person's own language switch and says the business default is coming with billing) |
| Tax & GST | `/settings/tax` | GST status, GSTIN, state, composition declaration; today these fields live on the Business page. This page shows them grouped, editing through the same `/business` endpoint. | `/business` |
| Payment settings | `/settings/payments` | Payment methods and UPI ID. Arrive with the selling branch (`PaymentMethods.tsx` in its plan). Until then the page says so and is hidden from the menu by leaving its module `payments` unbuilt. | selling branch |

Builder's call on each: if a field named here does not exist on the server, the page shows what exists and names what is coming; it never invents a setting.

### 6.4 Everything else

Existing work screens (Products, Stock, Customers, Suppliers, Import) change only by gaining breadcrumbs.

## 7. Constraints

- Coordinate with the provisioning session: it owns `Users.tsx`, roles and Access code; this project does not touch them. It is told before `Shell.tsx` or the i18n files are edited.
- Tests first, on MySQL for the server; Vitest for screens; one Playwright journey updated (`frontend/e2e/journey.spec.ts` expects the home page's present content).
- The existing console test convention: find the navigation by its accessible name, links by visible text.
- Commit by path only. Nothing from other sessions' working trees goes into a commit.
- No new dependencies. The sales chart is drawn with plain SVG like the console's SignUps chart.

## 8. Testing and done when

- Server: a Pest test per figure asserting value, tenant isolation (another tenant's rows never counted) and permission filtering (key absent without permission, null when the module is on but unbuilt). `IsolationCases` entry.
- Client: Vitest for the dashboard (cards appear only for present keys, null gives the empty state), the menu (groups in order, empty groups hidden, collapse state kept, current group open), Business Setup (the former setup content is all there), breadcrumbs.
- Browser: the journey test signs in and lands on a dashboard with figure cards, opens Administration › Business Setup and finds the bill preview.
- `npm run typecheck`, `npm test`, `vendor/bin/pest` all green; the apps build.

## 9. Left to the builder

- Exact card order on phones and the breakpoint at which the two columns collapse.
- The chart's visual details, within the light look's tokens.
- Which `lucide` icons the group headers use.
- Where the checklist logic lives (a small `setupStatus()` helper is suggested).
- Whether `PageTitle` or the Shell renders the crumbs, as long as screens declare them once.
