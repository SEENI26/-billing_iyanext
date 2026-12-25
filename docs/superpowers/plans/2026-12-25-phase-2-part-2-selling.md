# Phase 2, Part 2: Selling — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A business can quote, bill, deliver, take money, handle returns and print in English or Tamil, with every tax figure, stock change and balance explainable line by line.

**Architecture:** One set of document tables with a small definition per type (`Documents`). Issuing is one database transaction: number, stock, money ledger and payments together. The calculator exists twice, in PHP and TypeScript, and both must pass one shared file of cases. Preview, print and PDF use the same HTML.

**Tech Stack:** As part 1 (PHP 8.5, Laravel 13, Pest 5, MySQL 8.4, React 19, TanStack Query 5, Playwright). One new package: `bacon/bacon-qr-code` ^3.1 (BSD-2) for the UPI code. New on the server: a headless Chromium, called from the command line, and PHP's `intl` extension.

**Spec:** `docs/superpowers/specs/2026-12-25-phase-2-common-modules-design.md` (sections 4 to 8, 10 part 2, 11). Also `2026-12-25-super-admin-provisioning-design.md`, which changes people, roles and modules.

**Status:** approved by the owner on 2026-12-25. Building starts when the Super Admin provisioning branch is finished, except tasks 2 and 3, which touch none of its files. They are built on the branch `selling-calculator-and-pdf` and are brought in at the start of Task 1.

## Before starting

The Super Admin work is under way on the branch `super-admin-provisioning` and changes `users`, roles, the module list and the isolation tests. **Task 1 starts after that branch is finished**, from its result. Until then the two would edit the same files.

What this plan takes from it:
- Columns naming a person (`created_by`, `issued_by` …) refer to the business's membership, the same way `stock_adjustments.created_by` does by then.
- A role limited to its own records sees only the documents and payments it created. Another person's document answers 404.
- `sales` and `payments` become `is_built = true`. With `payments` off, only fully credited bills can be issued. With `stock` off, no stock moves.

## Global Constraints

- Tables: `TenantTable::columns()` and `::references()`; indexes start with `tenant_id`; models use `BelongsToTenant`. No `DB::table()` or scope escapes in `app/` outside Platform.
- Every new business route has an `IsolationCases` entry and a `permission:` middleware.
- No industry key in application code. Bill columns come from `ConfigResolver::documentColumns`.
- Quantities 3 decimals, rates 4, amounts 2, cost 6. bcmath in PHP, BigInt in TypeScript, strings in JSON. No floats.
- Purchase price, cost and profit never leave the server for a person without `products.see_purchase_price`.
- Numbers have no gaps and never repeat; at most 16 characters.
- Issued documents are never edited, except notes and transport details. Ledger rows are never changed or deleted.
- Rows are always locked in this order: documents (by id) → customer balance → stock (by product) → number counter.
- Never assume a GST rate. Never print a tax invoice for a sale listed as refused in design section 7.
- Lists: `{data, meta:{page,pages,total}}`. Errors: `{message, code, errors}`.
- All text in English and Tamil. Tests run on MySQL and are written first. Commit only when the owner asks.
- Before using a library API new to this project, check its current documentation.

## Not in this part

- **Part 3:** purchases and supplier payments (`party_entries` gains suppliers there).
- **Part 4:** old app import, dues list, reminders.
- **Phase 3:** batches, serial numbers, variants, price lists, box-and-piece units, POS screen. Their bill columns are plain text here.
- **Phase 4:** exports, SEZ, reverse charge, cess, TDS/TCS, E-Way Bills, e-invoices, GST returns.
- **Phase 5:** dashboard figures and reports.

## Review Focus

1. Two people take payment for the same bill at the same moment: it is never paid twice without anyone noticing. (Task 6)
2. A bill dated 31 March is saved on 1 April: it takes its number from the old year's series, without a gap in either. (Task 4)
3. The logo is replaced, the product renamed and the price changed after a bill: a reprint is unchanged. (Task 10)
4. A bill is returned in three parts with odd paise: the parts add up exactly to the bill. (Task 8)
5. A bill saves, the reply is lost, the cashier changes a quantity and saves again: they are told it was already saved, not that the change was. (Tasks 5 and 11)

## File Structure

```
shared/bill-cases.json                    figures both calculators must give
backend/app/Support/            MoneyWords.php
backend/app/Modules/
  Documents/  Models/{Document,DocumentLine,DocumentLink,DocumentCounter}, Definition, Status,
              BillCalculator, TaxMode, NumberSeries, DocumentWriter (drafts), Issuer, Canceller,
              Converter, ReturnMath, Snapshot, Approvals, SalePolicy
  Sales/      Http/{DocumentController,ConversionController,ApprovalController}, routes.php
  Payments/   Models/{PaymentMethod,Payment,PaymentAllocation,PartyEntry,PartyBalance}, PartyLedger,
              PaymentService, Allocator, Console/MoneyCheckCommand, Http/*, routes.php
  Printing/   Models/DocumentPrint, BillPage (HTML), PdfRenderer, UpiCode, Jobs/MakePdf, Http/PrintController, routes.php
backend/resources/views/print/  a4.blade.php (also A5), receipt.blade.php, parts/
backend/database/migrations/2026_12_27_00000{1,2,3,4}_*.php   settings, documents, money, prints
frontend/packages/ui/src/       totals.ts, totals.test.ts, decimal.ts
frontend/apps/tenant/src/screens/
  sales/      Sales, BillEditor, BillLines, CustomerPicker, ProductSearch, PaymentWindow, DocumentPage,
              ReturnForm, PrintWindow, Approvals, unfinished.ts
  payments/   Payments, ReceivePayment
  parties/Ledger.tsx, settings/{Invoice,PaymentMethods}.tsx
frontend/e2e/{selling,returns}.spec.ts
```

---

### Task 1: Settings the bills depend on

**Files:** Create the settings migration. Modify `states.php`, `CatalogueSeeder.php`, `database/catalogue/modules.php`, `InvoiceDefaults.php`, `InvoiceSettingsController.php`, `EntityFields.php`, `RoleTemplates.php`, `composer.json` (`ext-intl`). Test `tests/Feature/Settings/InvoiceSettingsTest.php`, `tests/Feature/Config/IndustryConfigTest.php`.

**Produces:**
- `states.uses_utgst`: true only for GST codes 04, 26, 31, 35, 38. `is_union_territory` stays, but it is also true for Delhi, Puducherry and Jammu & Kashmir, which charge SGST, so tax never reads it.
- Settings group `invoice` gains `upi_id?`, `round_total` (true), `discount_limit` ("10"), and `paper` accepts `a5`.
- `customers.credit_limit(14,2)?`; the field leaves `NOT_READY`. Blank means no limit.
- Permission `sales.approve_credit` ("Approve sales over the credit limit" / "கடன் வரம்பை மீறும் விற்பனைக்கு ஒப்புதல்"). Managers get it through `sales.*`.
- The migration gives existing businesses the new settings and leaves theirs alone.

**Number rule:** length = prefix + year part + the larger of `digits` and the digits of the next number. The year part is `26-27/`, or `2026/` when the financial year starts in January, and is there only with `reset_yearly`.

- [ ] **Step 1: Failing tests:**
  - Delhi (07), Jammu & Kashmir (01) and Puducherry (34) have `uses_utgst` false; Chandigarh and Ladakh have it true;
  - prefix `INV/`, 4 digits, yearly is accepted (14 characters); `INVOICE/`, 4 digits, yearly (18) gives 422 on `series.tax_invoice.prefix`; the same without the year (12) is accepted;
  - two types with the same prefix give 422;
  - `upi_id` `shop@okaxis` is accepted, `shop` gives 422; `discount_limit` 101 gives 422;
  - `credit_limit` is on the customer form only with the Customer Credit module on, and survives switching it off and on;
  - an existing business keeps its prefix, terms and columns after the migration.
- [ ] **Step 2:** Run `--filter='InvoiceSettings|IndustryConfig|EntityFields'`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4:** Run the whole backend suite. Expected: PASS.

### Task 2: The calculator, twice

**Files:** Create `shared/bill-cases.json`, `Documents/{BillCalculator,TaxMode}.php`, `packages/ui/src/{decimal,totals}.ts`. Test `tests/Unit/BillCalculatorTest.php`, `packages/ui/src/totals.test.ts`.

**Produces:**
- `enum TaxMode: none, same_state, other_state`; `TaxMode::for(Tenant $t, string $placeOfSupply): self`. Composition and unregistered businesses are always `none`.
- `BillCalculator::work(array $bill): array`, and in TypeScript `billFigures(bill: BillInput): BillFigures`, with the same keys:
  - in: `{tax, inclusive, round, discount: {type: percent|amount, value}|null, lines: [{quantity, rate, discount|null, gst_rate|null}]}`
  - out: `{lines: [{gross, discount, bill_discount, taxable, cgst, sgst, igst, total}], discount, taxable, cgst, sgst, igst, round_off, total, by_rate: [{gst_rate, taxable, cgst, sgst, igst}]}`
- `cgst`/`sgst` also hold UTGST; only its printed name differs.

**Rules, in order.** All rounding is half away from zero.
1. `gross` = quantity × rate, 2 decimals. Line discount: percent of gross, 2 decimals, or an amount no larger than gross. Net = gross − discount.
2. Bill discount: percent of the sum of nets, or an amount no larger than it. It is shared by net: each share is cut to whole paise, then the paise left go one each to the lines with the largest cut-off part, earlier lines first. Value = net − share.
3. Prices before tax: taxable = value. CGST = SGST = value × rate ÷ 200. IGST = value × rate ÷ 100.
4. Prices with tax: CGST = SGST = value × rate ÷ (2 × (100 + rate)). IGST = value × rate ÷ (100 + rate). Taxable = value − taxes.
5. `total` = sum of line totals, to the nearest rupee when `round`; `round_off` = the difference.

**Cases** (more are added in the same file; these are fixed):

| Lines | Tax | Prices | Taxable | CGST = SGST | IGST | Round off | Total |
|---|---|---|---|---|---|---|---|
| 3 × 99.99 at 18% | same | before tax | 299.97 | 27.00 | – | 0.03 | 354.00 |
| 3 × 99.99 at 18% | other | before tax | 299.97 | – | 53.99 | 0.04 | 354.00 |
| 1 × 10 at 18% | same | with tax | 8.48 | 0.76 | – | 0.00 | 10.00 |
| 1 × 10 at 18% | other | with tax | 8.47 | – | 1.53 | 0.00 | 10.00 |
| 1 × 1200 at 18% | same | with tax | 1016.94 | 91.53 | – | 0.00 | 1200.00 |
| 100 at 18% + 50 at 5%, ₹10 off the bill | same | before tax | 93.33 + 46.67 | 8.40 + 1.17 | – | −0.14 | 159.00 |
| three × 10 at 12%, ₹10 off the bill | same | before tax | 6.66, 6.67, 6.67 | 0.40 each | – | −0.40 | 22.00 |
| 2.5 × 40.4444 at 12%, 7.5% off the line, 5% off the bill | same | before tax | 88.85 | 5.33 | – | 0.49 | 100.00 |
| 100 at 0% + 100 at 18% | same | before tax | 200.00 | 9.00 | – | 0.00 | 218.00 |
| 3 × 99.99 at 18% | none | – | 299.97 | – | – | 0.03 | 300.00 |

For three × 10 with ₹10 off, the shares are 3.34, 3.33 and 3.33: the lines are equal, so the spare paisa goes to the first.

- [x] **Step 1: Failing tests:** both suites read every case from `shared/bill-cases.json`. Two properties on 500 random bills with a fixed seed: CGST always equals SGST, and shares of the bill discount add up to the discount exactly. With prices including tax and no rounding, the total equals the sum of the values.
- [x] **Step 2:** Run `--filter=BillCalculator` and `npx vitest run totals`. Expected: FAIL.
- [x] **Step 3: Implement** both. `decimal.ts` holds the BigInt arithmetic; `format.ts` uses it for `difference`.
- [x] **Step 4:** Run both. Expected: PASS.
- [x] **Step 5: Cross-check with the old app.** Run its `computeInvoiceTotals` over the same cases from the scratchpad, not from this repository. Expected differences, from a first run: it rounds the total tax and then splits it, giving 27.00 + 26.99 (ours 27.00 + 27.00), 0.03 + 0.02 on ₹1 at 5% (ours 0.03 + 0.03) and 0.77 + 0.76 on ₹10 with tax (ours 0.76 + 0.76). List every difference in the acceptance report; any not explained by this rule is a bug to find.

### Task 3: The PDF engine, proved with a Tamil bill

**Files:** Create `Printing/PdfRenderer.php`, `config/printing.php`, `resources/fonts/anek-tamil/*` (with its licence). Modify `.env.example`, `scripts/dev.sh`, `scripts/e2e-api.sh`. Test `tests/Feature/Printing/PdfRendererTest.php`.

A trial already showed that Chromium's command line joins Tamil letters correctly, cuts a receipt to its own length and takes 0.12 to 0.26 seconds. This task makes it a safe service.

**Produces:** `PdfRenderer::render(string $html, string $paper): string` (PDF bytes), `paper` = `a4|a5|thermal_80|thermal_58`. Throws `PrintingUnavailable` (503, code `printing_unavailable`) when the browser is missing, fails or takes over 20 seconds.

**Rules:** the path is `CHROMIUM_PATH`; `dev.sh` fills it from Playwright's copy. The program is started with an argument list, never through a shell; with its own empty profile folder; with every host name blocked, so a page can load nothing from outside. Input and output are in a private temporary folder, removed also after a failure. Fonts and pictures are inside the HTML. For receipts the renderer alone adds a small script that sets the paper length after measuring; the preview has no script.

- [x] **Step 1: Failing tests:** an 80 mm page is one page, 227 pt wide; 58 mm is 164 pt; 90 rows on A5 make 3 pages of 420 × 595 pt with the heading on each; a page pointing at a local web address started by the test makes no request to it; a missing browser gives `printing_unavailable`; no temporary file is left after success or failure.
- [x] **Step 2:** Run `--filter=PdfRenderer`. Expected: FAIL. **Step 3: Implement.** **Step 4:** Expected: PASS.
- [x] **Step 5:** Render one Tamil page with ₹, conjuncts and a long product name; look at it as an image. If letters are broken, stop and solve that before Task 10.

### Task 4: Documents, drafts and numbers

**Files:** Create the documents migration; `Documents/{Definition,Status,NumberSeries,DocumentWriter}.php` and models. Modify `InvoiceSettingsController.php`. Test `tests/Unit/DefinitionTest.php`, `tests/Feature/Documents/{DraftTest,NumberSeriesTest}.php`.

**Tables:**
- `documents`: `type(20)`, `status(10)` (draft, waiting, issued, cancelled), `number(16)?`, `customer_id?`, `document_date`, `due_date?`, `valid_until?`, `place_of_supply(2)`, `tax_mode`, `prices_include_tax`, `round_total`, `discount_type?`, `discount_value(14,4)?`; figures `discount`, `taxable`, `cgst`, `sgst`, `igst`, `round_off`, `total`, `settled` (14,2); `customer_name?`, `search_text(400)`, `snapshot` json?, `notes?`, `transport` json?, `request` json? (payments and reasons while waiting), `client_key` uuid, `client_hash(64)`, `corrects_id?`, `original_id?`, `reason?`, `created_by`, `issued_by?`, `issued_at?`, `cancelled_by?`, `cancelled_at?`, `cancel_reason?`, timestamps. Unique `(tenant_id, type, number)`, `(tenant_id, client_key)`. Index `(tenant_id, type, document_date, id)`, `(tenant_id, customer_id, document_date)`, `(tenant_id, status, id)`, `(tenant_id, original_id)`.
- `document_lines`: `document_id` (cascade), `position`, `product_id?`, `name`, `description?`, `hsn_sac?`, `unit`, `factor(14,6)` = 1, `quantity`, `rate`, `list_rate`, `mrp?`, `discount_type?`, `discount_value?`, `gst_rate?`, `values` json, the eight line figures, `unit_cost(18,6)?`, `restock?`. Index `(tenant_id, document_id, position)`, `(tenant_id, product_id)`.
- `document_links`: `from_line_id`, `to_line_id`, `quantity`; unique pair.
- `document_counters`: `type`, `year_key(7)` ('' when not yearly), `next_number`; unique `(tenant_id, type, year_key)`.

**Produces:**
- `Definition::of(DocumentType $t): Definition` with `stock` (out|in|null), `balance` (1|−1|0), `takesPayment`, `becomes` (types), `inParts`. `DocumentType` gains the internal type `opening_balance` (no lines, no number, not in the sales list), so an old balance can be paid, aged and explained like a bill. `DocumentType::numbered()` (all but that one) replaces `cases()` in the settings, defaults and column layouts, so it never shows there.
- `NumberSeries::take(DocumentType $t, string $date): string`, inside the issuing transaction only; `::next(DocumentType $t, string $date): string` for display.
- `DocumentWriter::save(?Document $draft, array $input, User $by): Document`, `::delete(Document $d): void`.
- Input: `{type: invoice|quotation|proforma|sales_order|delivery_challan, client_key, customer_id?, date, due_date?, valid_until?, place_of_supply?, lines: [{product_id, quantity, rate, discount?: {type, value}, description?, values?, from_line_id?}], discount?, notes?, transport?}`.

**Rules:**
- `invoice` becomes a bill of supply for a composition business, and for a registered business when every line is 0%; otherwise a tax invoice. An unregistered business's is titled "Invoice", with no GST or GSTIN.
- The place of supply starts as the customer's state, else the business's own. It is always shown and can be changed.
- Figures always come from `BillCalculator`. The rate may differ from the product's price; `list_rate` keeps the product's price at that time.
- A bill column with a product field of the same key is filled from the product. One without (batch, expiry, serial number) is typed on the line, at most 100 characters.
- The counter row is locked, and starts from the settings' `next_number` the first time a type is used and from 1 in each later year. From then on the settings screen shows and changes the counter, never to a number at or below one already used.
- The year comes from the document's date. The date may be in the past, never in the future.
- One draft is changed by its creator with `sales.create`, another person's with `sales.edit`; deleting another's needs `sales.delete`. At most 200 lines.

- [ ] **Step 1: Failing tests:**
  - every type's definition matches the table in design section 5;
  - a draft has no number, moves no stock, has no ledger row and can be deleted; an issued document cannot;
  - *Review focus 2:* with yearly series, bills dated 2027-03-31, 2027-04-01 and 2027-03-31 get `INV/26-27/0007`, `INV/27-28/0001`, `INV/26-27/0008`;
  - a transaction that fails after taking a number gives the same number to the next one;
  - starting number 101 in settings gives `0101` first; lowering it after use gives 422 on `next_number`;
  - number 10000 with 4 digits is written in full, and one that would pass 16 characters is refused, naming the setting to change;
  - registered, composition and unregistered businesses get the right type and tax for the same lines; Chandigarh to Chandigarh is `same_state`, to be named UTGST;
  - an unknown customer, product or another business's id gives 422 and saves nothing; a future date gives 422; quantity 0 gives 422;
  - a line with `gst_rate` null is allowed in a draft and flagged in `problems`.
- [ ] **Step 2:** Run `--filter='Definition|Draft|NumberSeries'`. Expected: FAIL. **Step 3: Implement.** **Step 4:** Expected: PASS, with `Architecture`.

### Task 5: Issuing, and the money ledger

**Files:** Create the money migration; `Payments/{PartyLedger,Allocator}.php` and models, `Console/MoneyCheckCommand.php`; `Documents/{Issuer,Snapshot,SalePolicy}.php`; `Sales/Http/DocumentController.php`, both `routes.php`. Modify `MovementKind.php` (`sale`, `sale_return`), `BusinessImageController.php`, `routes/console.php`. Test `tests/Unit/AllocatorTest.php`, `tests/Feature/Sales/IssueTest.php`, `tests/Feature/Payments/LedgerTest.php`, `tests/Concurrency/IssueRaceTest.php`.

**Tables:**
- `payment_methods`: `name`, `kind` (cash, upi, card, bank, cheque, other), `is_active`, `sort_order`; unique name. A business starts with Cash, UPI, Card, Bank transfer and Cheque.
- `payments`: `kind` (receipt, refund, opening), `customer_id?`, `payment_method_id?`, `paid_on`, `amount`, `used`, `reference(100)?`, `note?`, `status` (active, void), `void_reason?`, `voided_by?`, `voided_at?`, `document_id?` (taken with this bill), `client_key`, `position`, `created_by`; unique `(tenant_id, client_key, position)`; index `(tenant_id, paid_on, id)`, `(tenant_id, customer_id, paid_on)`.
- `payment_allocations`: from `payment_id?` or `credit_document_id?`, to `document_id?` or `refund_id?`, `amount`, `released_at?`. A database check allows exactly one source and one target.
- `party_entries` (append-only): `customer_id`, `kind` (opening, bill, debit_note, return, payment, refund, reversal), `amount` (above zero: owes more), `balance_after`, `source_type`, `source_id`, `reverses_id?` unique, `happened_on`, `user_id`, `created_at`; index `(tenant_id, customer_id, id)`.
- `party_balances`: `customer_id` unique, `balance`. Created with the customer, and by the migration for existing ones.

**Produces:**
- `Issuer::issue(Document $draft, array $payments, User $by): Document`, with payments `[{method_id, amount, reference?}]` and `use_advance?: amount`.
- `PartyLedger::post(int $customerId, string $kind, string $amount, string $sourceType, int $sourceId, string $date): PartyEntry`, `::reverse(string $sourceType, int $sourceId, string $date): void`, `::statement(Customer $c, ?string $from, ?string $to)`.
- `Allocator::settle(...)`: joins credits to debts, oldest first unless told which, and keeps `settled` and `used`.
- Routes: `GET sales`, `POST sales`, `GET|PUT|DELETE sales/{id}`, `POST sales/{id}/issue`, `PATCH sales/{id}/notes`. `POST` and `PUT` accept `action: draft|issue`, `payments`, `use_advance`, `expected_total`.
- `GET sales` filters: `q`, `type`, `status`, `customer`, `from`, `to`, `unpaid`.
- `php artisan money:check`, daily at 02:45: replays both kinds of balance, every `settled` and `used`, and every number series, and reports differences and gaps. Exit code 1 if any. It never repairs.

**Rules:**
- Issuing saves in one transaction, tried again up to 3 times when the database reports a deadlock.
- *Issue* is refused, naming the line, when a registered business's line has no GST rate, and with `not_supported_yet` for a `supply_type` other than `regular`.
- `expected_total` is what the screen showed. If the server's total differs, nothing is saved: 409 `total_changed` with the right figures.
- The same `client_key` again returns the first document with 200. The same key with different content gives 409 `saved_differently` with the saved document's id and number.
- A walk-in must be paid in full: 422 `walk_in_unpaid`. Payments above the total are refused for a walk-in and become an advance for a named customer. Taking payment needs `payments.create`.
- `snapshot` holds everything a print needs: business name, address, state, GSTIN, GST status, logo and signature paths; customer details; title, state-tax name, columns with both labels, terms, footer, payment details, UPI id, tax presentation, template version. Lines already hold their own copies.
- `BusinessImageController` keeps the old file once anything has been issued.
- Below-zero stock and a walk-in bill of ₹50,000 or more (GST asks for the buyer's name and address) come back as `warnings`, not errors. So does a composition business's sale to another state.
- `unit_cost` is copied from the stock movement.

- [ ] **Step 1: Failing tests:**
  - 3 × 99.99 at 18%, ₹354 paid as 200 cash and 154 UPI: number, two payments, `settled` 354.00, stock −3, balance 0.00, ledger rows +354, −200, −154;
  - ₹1180 with ₹500 paid: balance 680.00; the same for a walk-in gives `walk_in_unpaid`, and no number is used;
  - ₹300 advance, then a ₹1180 bill using it: balance 880.00;
  - a service line moves no stock; with below-zero selling refused, the bill gives `not_enough_stock` and leaves nothing behind;
  - the same request twice makes one bill; *Review focus 5:* the same key with quantity 4 gives `saved_differently` and the first bill stands;
  - a wrong `expected_total` saves nothing;
  - a cashier can issue with payment; a salesperson can issue only on credit; a role limited to its own records gets 404 for another's bill;
  - replies to a cashier contain no `unit_cost`;
  - a bill with every line at 0% is a bill of supply; a composition bill has no tax;
  - a customer with a bill cannot be deleted: 409 `in_use`;
  - `IssueRaceTest`: on committed data, 50 PHP processes issue bills for two products and three customers at once, listing products in mixed order. Numbers are 1 to 50 with no gap, no deadlock error, and `stock:check` and `money:check` pass. Ten processes with one `client_key` make one bill;
  - `money:check` exits 1 after a balance, a `settled` or a number is altered by hand.
- [ ] **Step 2:** Run `--filter='Allocator|IssueTest|LedgerTest|IssueRace'`. Expected: FAIL. **Step 3: Implement**, with isolation cases and activity entries. **Step 4:** Run the whole backend suite. Expected: PASS.

### Task 6: Payments after the bill

**Files:** Create `Payments/PaymentService.php`, `Payments/Http/{PaymentController,MethodController,LedgerController}.php`. Test `tests/Feature/Payments/{PaymentTest,MethodTest}.php`, `tests/Concurrency/PaymentRaceTest.php`.

**Produces:**
- `PaymentService::receive(array $input, User $by): Collection`, `::void(Payment $p, string $reason, ?array $replaceWith, User $by): void`, `::refund(array $input, User $by): Payment`, `::openingBalance(Customer $c, string $amount, string $kind, string $date, User $by): void` with kind `owes|advance`.
- Routes: `GET|POST payments`, `GET payments/{id}`, `POST payments/{id}/void`, `POST payments/refunds`, `PUT customers/{id}/opening-balance`, `GET customers/{id}/ledger?from&to`, `GET customers/{id}/open-bills`, `GET|POST settings/payment-methods`, `PATCH settings/payment-methods/{id}`.
- Receive input: `{client_key, customer_id, date, methods: [{method_id, amount, reference?}], bills?: [{document_id, amount}]}`. Without `bills` the oldest are paid first, and the rest is an advance.
- Customer payload gains `balance`, for people with `payments.view`.

**Rules:** receiving needs `payments.create`; refunds, opening balance and methods need `payments.edit`; voiding needs `payments.delete`. A refund cannot exceed what is unused. A payment already refunded cannot be voided. Voiding a walk-in's payment needs a replacement of the same amount, because a walk-in cannot owe. A used method is switched off, not deleted.

- [ ] **Step 1: Failing tests:**
  - ₹1000 over bills of 680 and 500: the first is settled, the second has 180 left; ₹1500 leaves an advance of 320;
  - naming ₹700 for a bill with 680 due gives 422 `more_than_due` and saves nothing;
  - *Review focus 1, `PaymentRaceTest`:* two processes each pay ₹680 against the same bill by name; one succeeds, the other gets `more_than_due`; `money:check` passes;
  - voiding a cheque makes the bills due again and restores the balance; voiding again gives 409 `already_void`;
  - void with replacement changes Cash to UPI on a walk-in's bill, which stays paid;
  - refunding ₹320 of a ₹320 advance leaves 0; ₹321 gives 422;
  - opening "owes 2500" can be paid like a bill; changing it to 2000 leaves both entries in the ledger; it is refused once a payment has used it;
  - the statement's opening line, entries and closing line add up for any two dates.
- [ ] **Step 2:** Run `--filter='PaymentTest|MethodTest|PaymentRace'`. Expected: FAIL. **Step 3: Implement**, with isolation cases. **Step 4:** Expected: PASS, with `Isolation|RouteCoverage`.

### Task 7: Cancelling and correcting

**Files:** Create `Documents/Canceller.php`. Test `tests/Feature/Sales/CancelTest.php`.

**Produces:** `Canceller::cancel(Document $d, string $reason, ?array $refund, User $by): Document`, `::correct(Document $d, string $reason, User $by): Document` (cancels, returns a new draft with `corrects_id`). Routes `POST sales/{id}/cancel`, `POST sales/{id}/correct`, both `sales.cancel`.

**Rules:** stock and ledger are reversed with today's date. Money from a named customer becomes their advance, which the payment window offers on the corrected bill. A walk-in's money cannot become an advance, so cancelling records it as paid back, by the same methods unless told otherwise. A document that an issued one was made from (an order with a challan, a challan with an invoice, a bill with a return or debit note) cannot be cancelled first: 409 `has_followers`, listing them.

- [ ] **Step 1: Failing tests:** cancelling ₹1180 with ₹500 paid gives balance −500.00, stock restored, number kept and `money:check` passing; the next bill does not reuse the number; a paid walk-in's bill records a refund of the full amount; an empty reason gives 422; twice gives 409 `already_cancelled`; an invoice made from a challan leaves the challan's stock out when cancelled; a cashier gets 403; correcting gives a draft with the same lines, and issuing it takes a new number.
- [ ] **Step 2:** Run `--filter=CancelTest`. Expected: FAIL. **Step 3: Implement.** **Step 4:** Expected: PASS, with `stock:check` and `money:check` in the tests.

### Task 8: From quotation to return

**Files:** Create `Documents/{Converter,ReturnMath}.php`, `Sales/Http/ConversionController.php`. Test `tests/Unit/ReturnMathTest.php`, `tests/Feature/Sales/{ConversionTest,ReturnTest,ChainTest}.php`, `tests/Concurrency/ReturnRaceTest.php`.

**Produces:**
- `Converter::draft(array $documentIds, DocumentType $to, User $by): Document`. Several challans of one customer can become one invoice. Route `POST sales/convert`.
- `Converter::left(Document $d): array` line id → quantity still open, counting only issued documents. Document payload gains `left` and `links`.
- `ReturnMath::part(array $line, string $before, string $now): array`.
- Routes `POST sales/{id}/returns` `{client_key, date, reason, lines: [{line_id, quantity, restock}], refund?: [{method_id, amount}]}` and `POST sales/{id}/debit-notes` `{client_key, date, reason, lines: [{description, amount, gst_rate}]}`, both `sales.edit`.

**Rules:**
- A quotation or proforma is converted once, whole; again only after the first result is cancelled. An order and a challan can be converted in parts, never beyond what is left. This is checked again when issuing, with the source locked.
- Rates, line discounts and a percentage off the bill are carried over; an amount off the bill is shared by value of the part. The draft can still be changed before issuing.
- An invoice line from a challan moves no stock; other lines on the same invoice do.
- **Return figures:** for each figure of a line, the part = round(figure × returned so far including now ÷ quantity) − round(figure × returned before ÷ quantity). The return that completes the bill gets the bill's total less the earlier returns; others are rounded like the bill.
- Goods come back at the cost they went out at, also when a challan took them out. Goods not fit to sell do not touch stock.
- The credit note first reduces what is due on its bill. The rest is an advance, or is paid back; for a walk-in it is always paid back.
- A debit note uses the original's place of supply and tax mode, and is due like a bill.

- [ ] **Step 1: Failing tests:**
  - *Review focus 4:* 3 × 33.35 at 18%, prices with tax: bill 84.79 + 7.63 + 7.63, total 100.00. Returned one at a time: taxable 28.26, 28.27, 28.26; CGST 2.54, 2.55, 2.54; totals 33.00, 33.00, 34.00;
  - returning 4 of 3 gives 422; `ReturnRaceTest`: two processes return the last piece, one succeeds;
  - 10 ordered, 6 delivered: 4 left; a second challan of 5 is refused; cancelling the first makes it 10 again;
  - an invoice from two challans plus one new line moves stock for the new line only;
  - a return after the product's rate and price changed uses the original's;
  - `ChainTest` (design point 5): stock 20; quotation 10 × 100 at 18% → order → challans of 6 and 4 → one invoice of 1180.00 → 500 paid → 3 returned fit to sell. Credit note 354.00, balance 326.00, stock 13; both checks pass;
  - a random run of 300 actions of every kind, including cancellations, with a fixed seed, ends with both checks passing (design point 6).
- [ ] **Step 2:** Run `--filter='ReturnMath|Conversion|ReturnTest|Chain|ReturnRace'`. Expected: FAIL. **Step 3: Implement**, with isolation cases. **Step 4:** Expected: PASS.

### Task 9: Approvals

**Files:** Create `Documents/Approvals.php`, `Sales/Http/ApprovalController.php`. Test `tests/Unit/SalePolicyTest.php`, `tests/Feature/Sales/ApprovalTest.php`.

**Produces:** `SalePolicy::reasons(Document $d, array $payments, User $by): array` of `discount|credit`. Routes `GET sales/approvals`, `POST sales/{id}/approve`, `POST sales/{id}/reject` (`note` required). `GET sales/approvals/count` for the menu.

**Rules:**
- Discount % = Σ max(0, quantity × `list_rate` − value after every discount) ÷ Σ quantity × `list_rate`. A raised price on one line does not hide a cut on another. More than the limit needs approval; exactly the limit does not. When every `list_rate` is 0 the discount is 0%.
- Credit: balance + unpaid part of this bill > `credit_limit`, with the module on and a limit set. The balance is read under its lock.
- Only invoices and bills of supply need approval. Someone holding the permission for every reason issues at once. Otherwise the document waits with no number, no stock change and the payments remembered, not recorded.
- Approving needs the permission for every reason, checks everything again and issues it under the approver's name and the original date. Rejecting returns it to a draft with the note.

- [ ] **Step 1: Failing tests:** price 100 sold at 90 passes with limit 10, and at 89.99 waits; two lines, one at 120 and one at 80, count as 10%; 8% off the line and 5% off the bill waits; an owner never waits; limit 5000, balance 4500, bill 1180 with 680 paid passes and with 679 paid waits; without the module no limit applies; a waiting bill uses no number and moves no stock; approving twice gives 409 `already_decided`; an approver without `approve_credit` gets 403 for a credit reason; after rejection the creator sees the note and can change the draft.
- [ ] **Step 2:** Run `--filter='SalePolicy|Approval'`. Expected: FAIL. **Step 3: Implement**, with isolation cases. **Step 4:** Run the whole backend suite. Expected: PASS.

### Task 10: Printing

**Files:** Create the prints migration, `Printing/{BillPage,UpiCode}.php`, `Jobs/MakePdf.php`, `PrintController`, the views, `Support/MoneyWords.php`. Test `tests/Unit/MoneyWordsTest.php`, `tests/Feature/Printing/{BillPageTest,PrintTest}.php`.

**Table:** `document_prints`: `document_id`, `copy_number`, `paper`, `language`, `output` (browser, pdf), `status` (ready, making, failed), `file_path?`, `user_id`, `created_at`; unique `(tenant_id, document_id, copy_number)`.

**Produces:**
- `BillPage::html(Document $d, string $paper, string $language, int $copy): string`, from the snapshot only.
- Routes: `POST sales/preview` (same body as a save; stores nothing; marked DRAFT), `GET sales/{id}/preview?paper&language` (not counted), `POST sales/{id}/prints` `{paper, language, output}`, `GET prints/{id}` (status), `GET prints/{id}/page`, `GET prints/{id}/file`. PDFs are made in the queue and deleted after a day; making one again gives the same page.

**What is on the page:**
- A4 and A5: logo, business and customer details, title, number, date, due date, place of supply with state code, the business's columns, tax by rate, totals, round off, amount in words, terms, payment details, UPI code, signature, page numbers, headings repeated on each page.
- 80 and 58 mm: the same facts in one column; long product names wrap.
- Tax invoice: "Tax payable on reverse charge: No". Composition: "Composition taxable person, not eligible to collect tax on supplies" at the top. Unregistered: no GST words.
- Second and later prints say *Duplicate*. Cancelled documents say CANCELLED across the page, drafts DRAFT.
- The UPI code carries the UPI id, business name, the amount left to pay when issued, and the number. It is left out when nothing was left.
- The amount in words is in Indian English ("Rupees one lakh twenty thousand and fifty paise only"), on Tamil bills too: PHP's Tamil number words are not good enough to print.
- Every piece of typed text is escaped. The page is served with a policy that allows no script and no outside address.

- [ ] **Step 1: Failing tests:**
  - *Review focus 3:* issue, keep the HTML, then change the logo, business name, product name, price, columns and terms; the page is identical except for the *Duplicate* mark;
  - a product named `<script>` and a customer note with `<img src=http://…>` appear as text;
  - the third print has `copy_number` 3; two prints at once get different numbers; previews are not counted;
  - UPI text for ₹680 left on `INV/26-27/0042` is `upi://pay?pa=shop%40okaxis&pn=…&am=680.00&cu=INR&tn=INV%2F26-27%2F0042`; a paid bill has none;
  - words for 1250.00, 120000.50 and 10000000.00;
  - each of the five main industries prints its own columns with its own values (design point 9);
  - another business gets 404 for the preview, page, status and file; a file path never appears in a reply;
  - the PDF job of a business that was suspended meanwhile makes no file.
- [ ] **Step 2:** Run `--filter='MoneyWords|BillPage|PrintTest'`. Expected: FAIL. **Step 3: Implement.** **Step 4:** Expected: PASS, with `Isolation`.
- [ ] **Step 5:** Make PDFs of a Tamil A4 bill with 40 lines, an A5 bill, and 80 mm and 58 mm receipts. Look at each beside its preview (design point 8). Fix what is wrong.

### Task 11: The billing screen

**Files:** Create `screens/sales/{BillEditor,BillLines,CustomerPicker,ProductSearch,PaymentWindow,PrintWindow,unfinished}.tsx`. Modify `session.ts` (`signOut`), `screenRegistry.ts`, both language files. Test `e2e/selling.spec.ts`, `unfinished.test.ts`.

Layout as drawn in design section 8, in the existing visual style. One screen serves every sales type; the type is chosen at the top.

- **Lines:** columns from `document_columns[type]`. Scanning an item already on the bill raises its quantity. Two products with one barcode ask which. Rate, discount and quantity are typed in place; figures come from `billFigures`.
- **Customer:** *Walk-in* first. Choosing one shows balance and state. *Add customer* and *Add product* open over the bill and return to it with the new one chosen.
- **Problems** are shown on the line they belong to: no GST rate, with *Set rate* for people who may edit products; below zero; discount over the limit ("will wait for approval").
- **Payment window:** starts with the full amount in cash. Add more methods, *Use advance*, change to return, *Balance on credit* (named customers only). *Save and print* prints on the business's paper; *Save* does not print.
- **Keys:** F2 search, F4 customer, F9 payment, Ctrl+Enter save and print, Esc back, `?` help. Each also has a button.
- **Phone:** lines are cards; total and *Take payment* stay at the bottom.
- **Unfinished bill:** kept on the device under business and person, with its `client_key`; offered again after a reload; removed on saving and at sign-out. When reopened, products no longer sold are marked.
- **Lost reply:** the same save is sent again with the same key. For `saved_differently` the screen says "This bill was already saved as INV/26-27/0042. Your later change is not in it." with *Open that bill* and *Start a new bill with these lines*.

- [ ] **Step 1: Failing journeys:**
  - a grocery owner bills two items to a walk-in with the keyboard alone, pays cash, sees the change and gets a printable receipt;
  - a bike shop finds a part by vehicle model, bills a named customer, takes part payment, and the rest is on credit;
  - 40 lines, a reload, and all 40 are still there; signing out and in as another person shows none;
  - *Review focus 5:* the reply to the first save is dropped, the quantity changed, and the message above appears; the server has one bill;
  - a cashier gives 15% off and is told it waits; the owner approves; the number appears;
  - the screen's total equals the saved total for every case in `shared/bill-cases.json` entered through the page's own calculation;
  - the first journey on a phone, and in Tamil.
- [ ] **Step 2:** `E2E_PORT=5283 e2e/run.sh selling`. Expected: FAIL. **Step 3: Build.** **Step 4:** Expected: PASS. **Step 5:** Look at phone, tablet and laptop screenshots in both languages and fix what is wrong.

### Task 12: The other selling screens

**Files:** Create `screens/sales/{Sales,DocumentPage,ReturnForm,Approvals}.tsx`, `screens/payments/*`, `screens/parties/Ledger.tsx`, `screens/settings/PaymentMethods.tsx`. Modify `PartyPage.tsx`, `settings/Invoice.tsx`, `Home.tsx`, `Activity.tsx`, language files. Test `e2e/returns.spec.ts`.

- **Sales:** one list with a type filter, status, dates, *Unpaid* and search by number or customer; status in words, not colour alone.
- **Document page:** the bill as printed, what it was made from and became, payments, prints, activity. Buttons only for what this person may do now: *Convert*, *Return*, *Extra charge*, *Take payment*, *Print*, *Correct*, *Cancel*. *Correct* and *Cancel* say what will happen to stock and money before confirming.
- **Return:** quantity left per line, *Goes back into stock* on each, and how money is returned.
- **Payments:** list with method and date; *Receive payment* by customer with their open bills; *Void* with a reason; *Pay back*.
- **Customer page:** balance in words ("Owes ₹680.00" / "Advance ₹500.00"), ledger between two dates, opening balance.
- **Approvals:** waiting bills with the reason, the figures behind it, *Approve* and *Reject*; a count in the menu for approvers.
- **Settings:** UPI id, rounding, discount limit, A5, payment methods, and a live example of each number with its length out of 16.

- [ ] **Step 1: Failing journeys:** the whole of `ChainTest` through the screens, ending with ₹326.00 owed; cancelling a paid bill shows the advance on the customer; a wrong method is corrected from Cash to UPI; a cashier sees no *Cancel* and is refused by the server when asked directly; the same list and document page in Tamil on a phone.
- [ ] **Step 2:** `E2E_PORT=5283 e2e/run.sh returns`. Expected: FAIL. **Step 3: Build.** **Step 4:** Expected: PASS. **Step 5:** Check screenshots as in Task 11.

### Task 13: Speed, documents and acceptance

**Files:** Create `tests/Performance/SellingSpeedTest.php`. Modify `README.md` (Chromium, `CHROMIUM_PATH`, `money:check`), `docs/{configuration,database}.md`, `docs/openapi.json`, the specs' status lines.

- [ ] **Step 1:** With 20,000 products and 100,000 bills in one business, medians of 20: saving a 10-line bill with payment within 1 second; product search within 200 ms; the first page of the sales list, a search by number and one by customer name within 300 ms. If one fails, fix the index or query, not the target.
- [ ] **Step 2:** Run everything: backend (parallel), concurrency, performance, `npx vitest run`, typecheck, both builds, the full browser run, Pint, `stock:check`, `money:check`.
- [ ] **Step 3:** Run `scripts/dev.sh` against the existing development database: migrations arrive, existing customers get a balance row, a PDF is made by the worker, and nothing is left running.
- [ ] **Step 4:** Regenerate the API and database documents. Write the acceptance report against design section 11 points 1 to 10 and 12, as far as they concern selling, with the list of paise differences from Task 2.
- [ ] **Step 5:** Make a set of sample bills for the accountant: same state, other state, union territory, prices with tax, mixed rates with 0%, composition, unregistered, credit note, debit note. List the questions below with them.

## For the accountant

No real business should issue bills before these are answered.

1. A registered business sells 0% and taxed goods together. This plan prints one tax invoice with both. Is that right for customers with a GSTIN, or are two documents needed?
2. CGST and SGST are each rounded, so a ₹1 item at 5% carries ₹0.06 tax, not ₹0.05. Is that acceptable for returns?
3. Goods sent with an invoice normally need three marked copies (recipient, transporter, supplier). This plan marks only original and *Duplicate*. Should printing offer the three?
4. Is a composition business's sale to another state to be refused? This plan warns.

## Notes from tasks 2 and 3

**Cross-check with the old app.** 20 of the 40 shared cases give the same figures. The others differ for four reasons, all in the old app's method; no difference is unexplained:

1. It rounds the total tax and then splits it, so CGST can be a paisa more than SGST. Ours are equal.
2. It keeps quantity × rate and percentage discounts unrounded. Ours rounds each line to the paisa, as it is printed.
3. It calculates with floats: 89.50 at 5% gives 4.47 there. Exactly it is 4.475, so 4.48.
4. With prices including tax it rounds the taxable value and the tax separately, so they need not add up to the price. Ours always do.

**Decided while building**
- `BillCalculator` throws `InvalidBill` naming the field; the screen's `billFigures` gives null while something typed is not usable yet. A line with no GST rate is worked out without tax; issuing refuses it.
- `CHROMIUM_PATH` may stay empty on a developer's machine: `config/printing.php` finds Playwright's copy. The scripts did not need changing. A server must set it.
- The browser that makes PDFs is also given none of the app's passwords or keys.

**For Task 10:** let only names wrap in the bill table, not codes or numbers, and keep the table's right border inside the page. Tamil text looks right on paper and screen, but copying it out of a PDF gives jumbled letters.
