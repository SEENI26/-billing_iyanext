# Phase 2, Part 1: Products, Customers, Suppliers and Stock — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A business can keep its products, customers and suppliers with its own industry's fields, load them from CSV, and see and correct its stock with a full history.

**Architecture:** Four new Laravel modules (`Parties`, `Catalog`, `Stock`, `Import`) on the Phase 1 tenancy and configuration engine. Every form, list and CSV file is driven by the business's effective fields. Stock is an append-only ledger with a running balance updated in the same transaction.

**Tech Stack:** As Phase 1 (PHP 8.5, Laravel 13, Pest 5, MySQL 8.4, React 19, TanStack Query 5, Playwright). No new packages.

**Spec:** `docs/superpowers/specs/2026-12-25-phase-2-common-modules-design.md` (sections 4, 6, 8, 9, 10 part 1, 11), and the platform design it builds on.

## Global Constraints

- Tables: `TenantTable::columns()` and `TenantTable::references()`; indexes start with `tenant_id`; models use `BelongsToTenant`. No `DB::table()` or scope escapes in `app/` outside Platform.
- Every new business route has an `IsolationCases` entry and a `permission:` middleware.
- No industry key in application code. Backend checks capabilities and fields.
- Quantities `DECIMAL(14,3)`, prices `DECIMAL(14,4)`, average cost `DECIMAL(18,6)`. Calculated with bcmath; sent as JSON strings; never floats in PHP or TypeScript.
- Purchase price, cost and stock value never leave the server for a person without `products.see_purchase_price`.
- Lists: `{data, meta:{page,pages,total}}`. Errors: `{message, code, errors}`.
- All text in English and Tamil: `backend/lang/ta.json`, `en.json` / `ta.json`.
- Tests run on MySQL. Tests first. No git commits: each task ends with its tests passing.
- Before using a library API new to this project, check its current documentation.

## Not in this part

Opening money balances, credit limits, supplier last price and "used on a bill" arrive with the ledgers and documents of parts 2 and 3. No other table is created ahead of its use, except `locations` (design, section 4).

## Review Focus

1. A person who cannot see purchase prices edits a product: the stored price must survive, not become blank. (Task 3)
2. Two people adjust the same product at the same moment: both changes count. (Task 4)
3. A CSV saved by Excel, with a byte-order mark, Tamil text, `1,250.00` as a price, or a leading-zero barcode: read correctly or refused with the row number, never silently altered. (Task 6)
4. A module is switched off and on again: values typed in its fields are still there. (Task 3)
5. *Save* on a stock adjustment is pressed twice on a slow connection: stock moves once. (Task 5)

## File Structure

```
backend/app/Support/            Decimal.php, ImageRedraw.php, Listing.php
backend/app/Modules/
  IndustryConfig/EntityFields.php         which fields a person may read and write; column/attribute split
  Parties/    Models/{Customer,Supplier}, PartyService, Http/PartyController, routes.php
  Catalog/    Models/{Product,ProductCategory,Brand,Unit,ProductSupplier}, ProductService, ProductLists,
              Http/{ProductController,ProductImageController,ProductListController}, routes.php
  Stock/      Models/{Location,StockBalance,StockMovement,StockAdjustment,StockAdjustmentLine},
              MovementKind, StockMath, StockService, AdjustmentService, Console/StockCheckCommand,
              Http/{StockController,AdjustmentController}, routes.php
  Import/     Models/ImportRun, CsvReader, Importers/{RowImporter,ProductRows,PartyRows}, Jobs/{CheckImport,RunImport},
              Http/ImportController, routes.php
backend/database/migrations/2026_12_26_00000{1,2,3,4}_create_{party,catalog,stock,import}_tables.php
frontend/packages/ui/src/format.ts
frontend/apps/tenant/src/screens/{products,parties,stock,import}/
frontend/e2e/stock.spec.ts
```

---

### Task 1: Groundwork

**Files:** Create `app/Support/{Decimal,ImageRedraw,Listing}.php`, `app/Modules/IndustryConfig/EntityFields.php`. Modify `CatalogueSeeder.php`, `database/catalogue/modules.php`, `AttributeValidator.php`, `BusinessImageController.php`, `scripts/dev.sh`, `composer.json`. Test `tests/Unit/DecimalTest.php`, `tests/Feature/Config/EntityFieldsTest.php`, `tests/Feature/Config/IndustryConfigTest.php`.

**Produces:**
- `Decimal::add|sub|mul|div(string $a, string $b, int $scale): string`, `Decimal::round(string $n, int $scale): string` (half away from zero), `Decimal::cmp(string, string): int`.
- `ImageRedraw::png(string $bytes, int $maxSide): string`, moved out of `BusinessImageController`.
- `Listing::respond(LengthAwarePaginator $page, Closure $payload): JsonResponse`.
- `EntityFields::for(string $entity, User $user): array` — the business's fields minus those whose `permission` the person lacks.
- `EntityFields::split(array $fields, array $values): array{columns: array, attributes: array}` by `storage`.
- `EntityFields::values(array $fields, Model $m): array` — field key → value from column or `attributes`.
- `EntityFields::searchText(string $entity, Model $m): string` — lower-cased searchable values joined by a space.
- `AttributeValidator::validate(string $entity, array $values, ?array $fields = null)`.

**New fields:** customer and supplier `state_code` (select; options built from `states.php`, value = GST code; column; sort 35) and `pin_code` (text, `^[1-9][0-9]{5}$`; column; sort 45); product `is_service` (boolean; column; sort 65; "Service (not stocked)" / "சேவை (இருப்பு இல்லை)").

- [x] **Step 1: Failing tests.**

```php
expect(Decimal::round('1.005', 2))->toBe('1.01')->and(Decimal::round('-1.005', 2))->toBe('-1.01');
expect(Decimal::mul('3', '0.1', 2))->toBe('0.30')->and(Decimal::div('10', '3', 6))->toBe('3.333333');
```
`it('adds a new field to a module that is already installed and keeps console edits')`: seed; delete the `state_code` definitions; rename `brand` to "Make"; seed again; `state_code` exists, `brand` is still "Make", no duplicates.
`it('hides a field from a person without its permission')`: `EntityFields::for('product', $cashier)` has no `purchase_price`; the owner's has.
- [x] **Step 2:** Run `php artisan test --filter='Decimal|EntityFields|already installed'`. Expected: FAIL.
- [x] **Step 3: Implement.** The seeder uses `firstOrCreate` for each permission, menu entry, column, widget and field of a module that already exists; it still leaves the module's own row and dependencies alone. `composer.json` requires `php ^8.4` (for `bcround`) and `ext-bcmath`, `ext-gd`. `dev.sh` also starts `php artisan queue:work --tries=3` and stops it with the rest.
- [x] **Step 4:** Run the whole backend suite. Expected: PASS, including the 116 existing tests.

### Task 2: Customers and suppliers

**Files:** Create the party migration, `app/Modules/Parties/*`. Modify `tests/Isolation/IsolationCases.php`, `lang/ta.json`. Test `tests/Feature/Parties/PartyTest.php`.

**Tables:** `customers`: `name`, `mobile(10)?`, `gstin(15)?`, `billing_address?`, `shipping_address?`, `state_code(2)?`, `pin_code(6)?`, `attributes` json, `search_text(700)`, `is_active`, timestamps; index `(tenant_id, is_active, name)`, `(tenant_id, mobile)`. `suppliers`: the same with one `address`.

**Produces:**
- `PartyService::save(string $entity, ?Model $party, array $input, User $by): Model`, `::delete(Model $party): void`.
- Routes, for `customers` and `suppliers`: `GET /{kind}?q&active&page`, `POST /{kind}`, `GET|PUT|DELETE /{kind}/{id}`, `PATCH /{kind}/{id}/active`. Names `customers.index` and so on.
- Payload `{id, is_active, values: {field key: value}, updated_at}`. The body of POST and PUT is the flat field values.

- [x] **Step 1: Failing tests:**
  - creates a customer with the industry's own fields and an owner's custom field; reads them back in `values`;
  - `mobile` "+91 98765 43210" is stored as `9876543210`; an invalid one gives 422 on `mobile`;
  - GSTIN `33AAPFU0939F1Z2` fills `state_code` with `33` when blank; with `state_code` `29` it gives 422 on `state_code`; a wrong check digit gives 422 on `gstin`;
  - `q=kav 98` finds "Kavitha" with mobile 98…; every word must match; `%` and `_` typed by the person are plain characters;
  - switched-off customers are left out of the list unless `active=0`;
  - a cashier can create a customer, and gets 403 for edit, delete and suppliers;
  - create, change, switch off and delete each write one activity entry;
  - delete removes a customer with no history. A foreign-key refusal becomes `ApiProblem('in_use', …, 409)`.
- [x] **Step 2:** Run `--filter=PartyTest`. Expected: FAIL.
- [x] **Step 3: Implement**, plus isolation cases for all routes (B's ids → 404).
- [x] **Step 4:** Run `--filter='Party|Isolation|Architecture|RouteCoverage'`. Expected: PASS.

### Task 3: Products

**Files:** Create the catalogue migration, `app/Modules/Catalog/*`. Test `tests/Feature/Catalog/{ProductTest,ProductListsTest}.php`.

**Tables:**
- `product_categories`: `parent_id?`, `name`; unique `(tenant_id, parent_key, name)`, where `parent_key` is a stored generated column `coalesce(parent_id, 0)`. `brands`: `name`, unique. `units`: `name`, `gst_code(3)?`, unique.
- `products`: `name`, `code(60)?` unique per tenant, `barcode(60)?` indexed and **not** unique (one barcode can carry two MRPs), `category_id?`, `subcategory_id?`, `brand_id?`, `unit_id`, `hsn_sac(8)?`, `gst_rate(5,2)?`, `purchase_price?`, `selling_price`, `mrp?`, `min_stock?`, `max_stock?`, `is_service`, `image_path?`, `attributes`, `search_text(1000)`, `is_active`.
- `product_suppliers`: `product_id`, `supplier_id`, `supplier_code(60)?`; unique pair.

**Produces:**
- `ProductService::save(?Product $p, array $input, User $by): Product`, `::delete(Product $p): void`, `::search(string $q, int $limit): Collection` (exact barcode or code first, then names starting with the text, then every word contained).
- `ProductLists::resolve(string $kind, string $name, ?int $parentId = null): int` finds a name ignoring case and extra spaces, or adds it. The form and CSV both send names, not ids.
- Routes: `products.{index,store,show,update,destroy,active}` as in Task 2, with filters `category`, `brand`; `GET products/search?q=&limit=`; `GET|POST|DELETE products/{id}/image`; `PUT products/{id}/suppliers` `[{supplier_id, supplier_code}]`; `GET product-lists`; `PATCH|DELETE product-lists/{kind}/{id}`, `kind` in `categories|brands|units`.
- Payload `{id, is_active, has_image, suppliers, values, updated_at}`.

Units in the first list offered: Nos, Kg, g, Litre, ml, Metre, Box, Pack, Dozen, Pair, with GST codes NOS, KGS, GMS, LTR, MLT, MTR, BOX, PAC, DOZ, PRS. They are added to a business only when used.

- [x] **Step 1: Failing tests:**
  - each of the five main industries creates a product with one of its own fields (solar wattage, bike vehicle model, ice cream flavour, stationery pieces per pack, grocery sold by weight) and finds it again through `values`; a field of another industry sent along is dropped;
  - a product with no GST rate returns `gst_rate: null`; one with `0` returns `"0.00"`. The two stay different;
  - `selling_price` "19.9999" comes back unchanged as a string;
  - *Review focus 1:* a role with `products.edit` but not `see_purchase_price` saves the form; the stored price is unchanged, and no reply contains the key `purchase_price`;
  - *Review focus 4:* save `composition`, switch `medicine` off, edit the product, switch it on: `composition` is still there;
  - "pens", " Pens " and "PENS" are one category; a subcategory without a category gives 422;
  - a duplicate code gives 422 on `code`; a duplicate barcode is accepted, and search returns both products;
  - `max_stock` below `min_stock` gives 422 on `max_stock`;
  - search orders the exact barcode first, and finds by Tamil name and by part number;
  - an image is redrawn, private to the business and removed with the product; a file that only claims to be an image gives 422;
  - renaming a brand changes it on every product and in search; deleting one in use gives 409 `in_use`;
  - another business's supplier, category or brand id gives 404 or 422 and changes nothing.
- [x] **Step 2:** Run `--filter='ProductTest|ProductListsTest'`. Expected: FAIL.
- [x] **Step 3: Implement.** On update, `attributes` = stored values overwritten by the fields this person may write. `search_text` is rebuilt on save. An artisan command `search:rebuild` rebuilds it for all businesses, each inside `TenantContext::run`, for use after an administrator changes which fields are searchable.
- [x] **Step 4:** Add isolation cases; run `--filter='Catalog|Isolation|Architecture|RouteCoverage'`. Expected: PASS.

### Task 4: The stock ledger

**Files:** Create the stock migration, `Stock/{MovementKind,StockMath,StockService}.php`, models, `Console/StockCheckCommand.php`. Modify `routes/console.php`. Test `tests/Unit/StockMathTest.php`, `tests/Feature/Stock/LedgerTest.php`, `tests/Concurrency/StockRaceTest.php`.

**Tables:**
- `locations`: `name`, `is_default`; unique `(tenant_id, name)`.
- `stock_balances`: `location_id`, `product_id`, `quantity`, `average_cost`; unique `(tenant_id, location_id, product_id)`.
- `stock_movements` (append-only): `location_id`, `product_id`, `kind`, `quantity` (signed), `unit_cost`, `balance_after`, `average_after`, `source_type(40)`, `source_id`, `reverses_id?` unique, `user_id?`, `happened_on` date, `created_at`; index `(tenant_id, product_id, id)`, `(tenant_id, source_type, source_id)`.

**Produces:**
- `enum MovementKind: opening, adjustment, reversal` (parts 2 and 3 add their own).
- `StockMath::apply(string $qty, string $avg, string $change, ?string $cost): array{0: string, 1: string}`.
- `StockService::move(MovementKind $kind, string $sourceType, int $sourceId, array $lines, string $date): array`, with lines `[{product_id, quantity, unit_cost?}]`; `::reverse(string $sourceType, int $sourceId, string $date): array`; `::levels(array $productIds): array` keyed by product id.
- `php artisan stock:check`, scheduled daily: replays each ledger and reports, never repairs, a difference. Exit code 1 if any.

**Rules for `StockMath::apply`:**
1. In, with stock above zero: average = (qty × avg + change × cost) ÷ new qty, 6 decimals.
2. In, with stock at or below zero: average = the incoming cost.
3. Out without its own cost: average unchanged; the movement records the average.
4. Out with its own cost (reversing something that came in): average = (qty × avg − change × cost) ÷ new qty; if the new quantity is zero or less, or the result is negative, the average is unchanged.
5. In without a cost: uses the current average.

- [x] **Step 1: Failing tests:**

```php
expect(StockMath::apply('10', '100', '10', '120'))->toBe(['20.000', '110.000000']);
expect(StockMath::apply('20', '110', '-5', null))->toBe(['15.000', '110.000000']);
expect(StockMath::apply('-3', '50', '10', '60'))->toBe(['7.000', '60.000000']);
expect(StockMath::apply('20', '110', '-10', '120'))->toBe(['10.000', '100.000000']);
expect(StockMath::apply('5', '10', '-5', '10'))->toBe(['0.000', '10.000000']);
```
  - reversing a source returns quantity and average to where they were; reversing it twice gives 409 `already_reversed`;
  - a service product in `lines` is skipped; a movement cannot be updated or deleted;
  - `move()` outside a transaction throws;
  - `stock:check` passes after 200 random movements with reversals, and exits 1 after a balance is altered by hand;
  - *Review focus 2, `StockRaceTest`:* on committed data, ten PHP processes each move two products by −1, half of them listing the products in reverse order. Final quantities are exactly 10 lower, there is no deadlock error, and `stock:check` passes. The test removes its own business afterwards.
- [x] **Step 2:** Run `--filter='StockMath|Ledger|StockRace'`. Expected: FAIL.
- [x] **Step 3: Implement.** The balance row is created with the product, so there is always a row to lock. `move()` locks balances with `lockForUpdate()` in `product_id` order. `AppendOnly` says "Audit entries"; make its message neutral.
- [x] **Step 4:** Run the same filter plus `Architecture`. Expected: PASS.

### Task 5: Opening stock, levels and adjustments

**Files:** Create `Stock/AdjustmentService.php`, `Stock/Http/*`, `Stock/routes.php`. Modify `ProductService`, `ProductController`. Test `tests/Feature/Stock/{LevelsTest,AdjustmentTest}.php`.

**Tables** (in the stock migration): `stock_adjustments`: `reason` (damaged, lost, found, count, own_use, other), `note(500)?`, `adjusted_on`, `status` (waiting, applied, rejected), `created_by`, `decided_by?`, `decided_at?`, `client_key` uuid; unique `(tenant_id, client_key)`. `stock_adjustment_lines`: `stock_adjustment_id`, `product_id`, `change`, `counted?`, `system_quantity`.

**Produces:**
- `opening_stock` in a new product posts one `opening` movement at the purchase price (0 if none). Afterwards the field is not accepted; stock changes only through movements.
- Product payload gains `stock: {quantity, status: ok|low|out|over|service}`, plus `average_cost` and `value` with `products.see_purchase_price`.
- Routes: `GET stock?status&q&page` (also `meta.total_value`, by permission), `GET stock/{product}/movements`, `GET|POST stock/adjustments`, `POST stock/adjustments/{id}/approve|reject`, `GET|PUT settings/stock` `{allow_negative}` (default true).
- Adjustment line input: `{product_id, change}`, or `{product_id, counted}` when the reason is `count`.

- [x] **Step 1: Failing tests:**
  - opening 12.5 at 40 gives quantity `12.500`, value `500.00` and one movement; editing the product with `opening_stock: 99` changes nothing;
  - status: below or at minimum is `low`, zero or less is `out`, above maximum is `over`; the low filter lists `low` and `out` and leaves out services and switched-off products;
  - damaged and lost and own use only reduce, found only adds; the wrong sign gives 422;
  - counted 7 when the system says 10 stores change −3, and applies −3 even if two were sold before approval;
  - someone with `stock.create` only: status `waiting`, stock unchanged. After approval by someone with `stock.approve` it moves once; approving again gives 409 `already_decided`. Rejecting needs a note;
  - someone with `stock.approve`: applied at once;
  - *Review focus 5:* the same `client_key` sent twice returns the same adjustment and moves stock once;
  - with `allow_negative` false, taking more than there is gives 422 naming the product; with true it succeeds;
  - a salesperson's stock reply has no cost or value;
  - a product with movements cannot be deleted: 409 `in_use`; it can be switched off.
- [x] **Step 2:** Run `--filter='Levels|Adjustment'`. Expected: FAIL.
- [x] **Step 3: Implement**, with isolation cases and activity entries.
- [x] **Step 4:** Run the whole backend suite. Expected: PASS.

### Task 6: CSV import

**Files:** Create the import migration, `app/Modules/Import/*`. Test `tests/Unit/CsvReaderTest.php`, `tests/Feature/Import/CsvImportTest.php`.

**Table:** `import_runs`: `kind` (products, customers, suppliers), `status` (checking, ready, importing, done, failed), `file_path`, `counts` json, `problems` json (first 200), `skipped_path?`, `user_id`, timestamps.

**Produces:**
- `CsvReader::rows(string $path): iterable` of `[line number, header => value]`.
- `RowImporter`: `headers(User $by): array`, `check(array $row): array{status: new|exists|problem, errors: array}`, `import(array $row): void`.
- Routes: `GET imports/sample/{kind}`, `POST imports` (`kind`, `file`), `GET imports/{id}`, `POST imports/{id}/confirm`, `GET imports/{id}/skipped`.

**Rules:** at most 5 MB and 10,000 rows. The sample's headings are the business's own field names in the person's language; a heading in English, Tamil or as the field key is understood. Select fields accept the label or the value; yes/no fields accept yes/no, ஆம்/இல்லை, 1/0. Money and quantities may use Indian or Western comma grouping. A product is matched by code, else barcode, else name; a customer or supplier by GSTIN, else mobile, else name. Rows that match are skipped as "already here". Good rows are imported and the rest offered as a file with a *Problem* column. Checking and importing run as queue jobs, in batches of 200 rows per transaction, and a repeated job skips what is already in.

- [x] **Step 1: Failing tests:**
  - *Review focus 3:* a file with a BOM and Tamil names reads correctly; `"1,250.00"` and `"1,25,000"` become `1250.00` and `125000`; barcode `0012345` keeps its zeros; `1.2E+12` in a barcode or code is a problem row ("Excel changed this number…"); a file that is not UTF-8 is refused, saying to save it as "CSV UTF-8";
  - semicolon-separated and quoted multi-line cells read correctly; an unknown heading is reported and ignored; a missing required heading is refused;
  - nothing is saved before confirm; then 3 good rows, 1 bad and 1 duplicate give counts new 3, problem 1, exists 1, and opening stock is posted;
  - the same file again gives new 0; the same name twice inside one file counts once;
  - confirming twice gives 409 `already_started`;
  - someone without `see_purchase_price` gets no such heading, and the column is refused if sent;
  - the skipped file puts `'` before a cell that starts with `=`, `+`, `-` or `@` and is not a number;
  - another business's run gives 404 on all four routes.
- [x] **Step 2:** Run `--filter='Csv'`. Expected: FAIL.
- [x] **Step 3: Implement.** Rows go through `ProductService::save` and `PartyService::save`, so there is one set of rules.
- [x] **Step 4:** Run `--filter='Csv|Isolation|RouteCoverage'`. Expected: PASS.

### Task 7: Shared frontend parts

**Files:** Create `packages/ui/src/{format.ts,format.test.ts,DataList.tsx}`. Modify `DynamicForm.tsx`, its test, `types.ts`, `screenRegistry.ts`, `App.tsx`, `Shell.tsx`, both language files.

**Produces:**
- `money(value: string | null, language): string` → `₹1,25,000.00`; `quantity(value, unit?)` drops trailing zeros. Both pass strings to `Intl.NumberFormat`.
- `DynamicForm` props `suggestions?: Record<string, string[]>` (a `datalist`) and `omit?: string[]`.
- `FieldDefinition` gains `show_in_list`, `is_searchable`.
- `DataList({ fields, rows, href, extra })`: a table from tablet width up, cards on a phone; its columns are the fields with `show_in_list`.
- `useListPage(path, filters)`: search text (waits 250 ms), page and filters kept in the address bar.
- `Screen.nested?: true`: routes `path/*`, menu link without the `/*`.

- [x] **Step 1: Failing tests:** `money('125000.5','en')` is `₹1,25,000.50`; `money('0.1')` is `₹0.10`; `quantity('12.500','Kg')` is `12.5 Kg`; a suggestion can be picked or ignored; `omit` leaves a field out of the form and of what is sent; `DataList` shows only list fields.
- [x] **Step 2:** `npm test`: FAIL. **Step 3:** implement. **Step 4:** `npm test && npm run typecheck`: PASS.

### Task 8: Product, customer and supplier screens

**Files:** Create `screens/products/{Products,ProductForm,ProductPage}.tsx`, `screens/parties/{Parties,PartyPage}.tsx`. Modify `screenRegistry.ts`, `ImagePicker.tsx` (takes a URL instead of a fixed kind), language files.

- **Products:** search, category and brand filters, *Add product*, *Import*. Rows show the list fields, stock with a status word (not colour alone) and price.
- **Product page:** details, image, suppliers, stock history. *Stop selling* / *Sell again*; *Delete* only for a product with no history.
- **Add product** has *Save* and *Save and add another*, which keeps category, brand, unit and GST rate.
- **Customers and suppliers** share one screen, configured by kind.
- Buttons appear only for people allowed to use them. An empty list says what to do first. Names that already exist are suggested, never forced.

- [x] **Step 1:** Write `e2e/stock.spec.ts` journeys, failing: a stationery owner adds a product with pieces per pack, finds it, edits it and stops selling it; a bike shop finds a part by vehicle model; a customer is added with a GSTIN and the state fills itself; the same in Tamil.
- [x] **Step 2:** Build the screens. **Step 3:** `npm run e2e`: PASS. **Step 4:** Look at phone, tablet and laptop screenshots in both languages and fix what is wrong.

### Task 9: Stock and import screens

**Files:** Create `screens/stock/{Stock,AdjustmentForm,Adjustments}.tsx`, `screens/import/Import.tsx`; language files.

- **Stock:** tabs *Levels*, *Adjustments*, *Waiting for approval* (with a count, only for approvers); filters all, low, out, over; total value by permission; the "allow selling below zero" switch for people with `settings.edit`.
- **Adjustment:** reason first, then products by search or barcode, then quantity. *Count* asks "How many are there?" and shows the difference. One `client_key` per opened form.
- **Import:** download sample → choose file → see counts and problems by row → import → result with the skipped rows to download. Progress is polled every 2 s and survives a reload.

- [x] **Step 1:** Add journeys, failing: an adjustment by a cashier-like role waits and the owner approves it; a count correction shows the right history line; a 5-row CSV with one bad row imports four; a low product appears under *Low*.
- [x] **Step 2:** Build. **Step 3:** `npm run e2e`: PASS. **Step 4:** Check screenshots as in Task 8, and complete an adjustment with the keyboard alone.

### Task 10: Speed, documents and acceptance

**Files:** Create `backend/tests/Performance/SearchSpeedTest.php` (group `performance`, left out of the normal run). Modify `README.md`, `docs/{configuration,database}.md`, `docs/openapi.json`, `scripts/test-summary.sh`, both specs' status lines.

- [x] **Step 1:** With 20,000 products in one business and 20,000 in another, `products/search` for a barcode, a name start, a middle word and a Tamil word each answer within 200 ms (median of 20). Record the numbers. If one fails, fix the index or query, not the target.
- [x] **Step 2:** Run everything: backend (`--parallel`), concurrency, performance, `npm test`, `npm run typecheck`, `npm run e2e`, `npm run build`, `vendor/bin/pint --test`, `php artisan stock:check`.
- [x] **Step 3:** Run `scripts/dev.sh` against the existing development database: the new fields and tables arrive, an import finishes through the worker, and nothing is left running after stopping.
- [x] **Step 4:** Regenerate the API and database documents; write the acceptance report against the design's section 11 points that belong to this part: 1, 6 (stock), 7 (purchase prices), 9 (fields), 10 (search), 12 (phone).

## Acceptance report, 2026-12-25

Checked against section 11 of the design, for the points that belong to this part.

| Point | Result | Shown by |
|---|---|---|
| 1. Businesses never see each other's data | Holds for products, people, stock, pictures and imports | `tests/Isolation`: every business route is tried as another business |
| 6. Balances match the ledger | Holds, also with ten people changing the same products at once | `StockRaceTest`, `php artisan stock:check` |
| 7. Purchase prices hidden from a cashier | Holds in lists, forms, stock value, history, imports and the activity log | `ProductTest`, `LevelsTest`, `CsvImportTest` |
| 9. Each industry shows its own fields | Holds on product forms and lists; bills come in part 2 | `ProductTest`, `e2e/business.spec.ts` |
| 10. Product search within 200 ms | 24 to 31 ms with 20,000 products in each of two businesses; bills come in part 2 | `tests/Performance/SearchSpeedTest.php`, median of 20 on the development machine |
| 12. Phone, and keyboard alone | Holds for the screens of this part; a stock correction is completed by keyboard | `e2e/stock.spec.ts`, screenshots at three sizes in both languages |

`scripts/dev.sh` was run on the existing development database: the new tables arrived, 300 rows were imported by the
background worker in about 5 seconds, and nothing was left running.
