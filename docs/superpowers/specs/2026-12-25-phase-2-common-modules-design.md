# Phase 2: Common business modules — design

- **Date:** 2026-12-25
- **Status:** approved by the owner on 2026-12-25, including the decisions in section 12. Part 1 (products, people, stock, import) was built on 2026-12-25; parts 2 to 4 are not.
- **Builds on:** [the platform design](2026-12-25-multi-industry-billing-platform-design.md). Its rules on tenant isolation, the configuration engine, money and module boundaries apply here unchanged.

## 1. Intent

After Phase 1 a business can register and set itself up, but cannot sell anything. After Phase 2 it can run its day: add products, buy stock, bill customers, take money, handle returns, and see who owes what. The same screens serve every industry; the fields and bill columns come from the business's own configuration.

## 2. Scope

**In this phase**

| Area | What works at the end |
|---|---|
| Products | Create, edit, stop selling; categories and subcategories, brands, units, codes, barcode, prices, GST rate, HSN/SAC, image, suppliers; the industry's extra fields |
| Stock | Opening, current, minimum and maximum stock; adjustments with a reason; full history per product; stock value; low-stock list |
| Customers, suppliers | Details, ledger, history, outstanding, opening balance, advances |
| Sales | Quotation, proforma, sales order, delivery challan, tax invoice, bill of supply, sales return and credit note, debit note; drafts; cancelling; duplicate printing |
| Purchases | Purchase order, goods receipt (also partial), purchase bill, purchase return, price history |
| Payments | Cash, UPI, bank, card and the business's own methods; several methods on one bill; part payments; advances; paying suppliers; refunds |
| Printing | Preview, A4 and A5 PDF, 58 mm and 80 mm receipts, in English or Tamil |
| Approvals | Discounts over a limit, purchases, stock adjustments, sales over a credit limit |
| Bringing data in | The old app's backup file; CSV files of products, customers and suppliers |

**Not in this phase**

- **Phase 3:** what each industry module *does*: batches and expiry, serial numbers, variants, combos, add-ons, wholesale price lists, box-and-piece units, several locations, the counter (POS) screen, label printing, project quotations. Their *fields* already appear on forms and bills in Phase 2.
- **Phase 4:** the complete GST engine, returns and E-Way Bills. Section 7 lists exactly which sales Phase 2 can bill.
- **Phase 5:** dashboards, reports, Excel export, expenses.
- **Sending reminders automatically.** Phase 2 lists who owes money and opens a ready-written WhatsApp or email message; the user presses send. Automatic sending needs a paid message provider.

**This phase fails, even if the screens work, if:** a bill shows a wrong tax or total; stock or a balance cannot be explained line by line; two bills get the same number; or a reprint differs from the original.

## 3. Approaches considered

**How documents are stored**

| | Approach | Trade-off |
|---|---|---|
| **A (chosen)** | One set of tables for every sales and purchase document, with a `type`. A small definition per type says what it does: moves stock or not, changes a balance or not, shows tax or not, what it can become. | Totals, numbering, printing and "turn this quotation into an invoice" are written once. Needs strict checks per type. |
| B | Separate tables for each type | Clear tables, but twelve copies of the same logic that drift apart. |
| C | One table for sales, one for purchases | Halfway: still two copies of totals, returns and links. |

**How stock and balances are kept**

| | Approach | Trade-off |
|---|---|---|
| **A (chosen)** | Two append-only ledgers, one for stock and one for money owed. Nothing is edited; a cancellation adds an opposite entry. A running total per product and per customer is updated in the same database transaction, and a nightly check recomputes it from the ledger. | Every figure can be explained; reading is fast. |
| B | Store only the current figure | Simple, but nobody can say why the stock is 7. |
| C | Recalculate from all documents each time (the old app's way) | Always right, but too slow for a shop with years of bills. |

**How PDFs are made**

| | Approach | Trade-off |
|---|---|---|
| **A (chosen)** | A headless Chromium browser on the server prints the same HTML the preview shows | Tamil letters join correctly, and preview, print and PDF match. The server needs Chromium (fits the VPS already planned). |
| B | A PHP PDF library | Lighter to host, but Tamil shaping and layout are weaker, and preview and PDF would use different renderers. |

The first build step for printing is a small proof with a Tamil bill, before anything depends on it.

## 4. Data model

New backend modules: `Catalog` (products), `Parties` (customers, suppliers), `Stock`, `Documents` (the shared engine), `Sales`, `Purchases`, `Payments`, `Printing`, `Import`. All tables follow the tenant rules of the platform design, section 5.1.

- **Catalog:** `products`, `product_categories` (two levels), `brands`, `units`, `product_suppliers` (supplier's code, last price).
- **Parties:** `customers`, `suppliers`.
- **Search:** products, customers and suppliers each carry one `search_text` column built from their searchable fields. This replaces the separate index table of the platform design, section 6: it is simpler, and the speed target in section 11 is measured. Extra fields go in `attributes`.
- **Stock:** `locations` (one per business for now, so Phase 3 can add more without rebuilding the ledger), `stock_movements` (append-only), `stock_balances` (running quantity and average cost), `stock_adjustments`.
- **Documents:** `documents`, `document_lines`, `document_links` (which line came from which line, and how much), `document_counters`, `document_prints`.
- **Payments:** `payment_methods`, `payments`, `payment_allocations` (which payment paid which document), `party_entries` (the append-only money ledger), `party_balances`.
- **Import:** `import_runs`, `import_records` (old id → new id, so running it twice adds nothing twice).

**Changes to Phase 1 configuration**

- Customers and suppliers gain **State** and **PIN code**. GST cannot be worked out without the state.
- Invoice settings gain a UPI ID (printed as a QR code), rounding, and a discount limit. (The signature image already exists.)
- Products gain a **service** switch, for things that are sold but never stocked.
- Numbers that restart each year include the year, for example `INV/26-27/0001`. GST allows at most 16 characters, and the settings screen refuses a format that would exceed it.

**Quantities** have three decimals, **rates** four, **amounts** two. **Lines keep a unit and a conversion factor** (always 1 in Phase 2) ready for box-and-piece selling.

## 5. What each document does

| Document | Number | Stock | Balance | Can become |
|---|---|---|---|---|
| Quotation | QT | – | – | Sales order, proforma, invoice |
| Proforma | PI | – | – | Invoice |
| Sales order | SO | – | – | Challan, invoice (also in parts) |
| Delivery challan | DC | Out | – | Invoice |
| Tax invoice / bill of supply | INV / BOS | Out, unless a challan already took it out | Customer owes | Sales return, debit note |
| Sales return (credit note) | CN | In, for goods fit to sell | Customer owes less | – |
| Debit note (extra charge) | DN | – | Customer owes more | – |
| Purchase order | PO | – | – | Goods receipt, purchase bill (also in parts) |
| Goods receipt | GR | In | – | Purchase bill |
| Purchase bill | PB, plus the supplier's own number | In, unless a receipt already brought it in | We owe | Purchase return |
| Purchase return | PR | Out | We owe less | – |

**Life of a document:** draft → (waiting for approval) → issued → possibly cancelled.

1. **A draft has no number** and changes nothing. Drafts can be deleted.
2. **Issuing happens all at once or not at all:** number, stock, balance and payments are one transaction. The number is taken from a locked counter, so numbers have no gaps and never repeat.
3. **Pressing save twice, or a retry after a lost connection, makes one document.** The screen sends a unique key with each save, and the server returns the first result for a repeat.
4. **An issued document keeps its own copy** of the business, customer and product details. A later price or address change never alters a reprint.
5. **Issued documents that carry money or stock cannot be edited.** *Correct* cancels the bill and opens a filled-in copy that gets a new number. Notes and transport details stay editable. Every change is in the activity log.
6. **Cancelling** needs `sales.cancel` (or `purchases.approve`) and a reason. The number stays used, the print says CANCELLED, stock and balance are reversed, and money already received becomes the customer's advance. A bill with a return against it cannot be cancelled until the return is.
7. **Returns are made from the original document**, at its rates and taxes, and never for more than is left to return. Each line says whether the goods go back into stock.
8. **Printing again** marks the copy *Duplicate*, and prints are counted.
9. Products, customers and suppliers with history are switched off, not deleted.

## 6. Stock, payments and approvals

**Stock**

- Selling more than is recorded shows a warning and is allowed, because shops often bill goods before entering the purchase. A business can switch this to "refuse". Services never touch stock.
- Stock is valued at **weighted average cost**. Cost excludes GST for a GST-registered business and includes it for the others. An entry with an earlier date does not change the cost of sales already made.
- An adjustment needs a reason: damaged, lost, found, count correction, own use, other.
- When two people sell the last item at once, the second is checked against the updated stock.

**Payments**

- A payment records who, date, method, amount and reference. It can cover several bills, and one bill can have several payments. Money not matched to a bill is an advance.
- "Credit" is not a payment method: it is the unpaid part of a bill. The payment window shows it as *Balance on credit*.
- **A credit sale needs a named customer.** A walk-in sale must be paid in full.
- Cash given above the bill shows the change to return; only the bill amount is recorded.
- Wrong payments and bounced cheques are voided with a reason, never deleted.
- The Customer Credit module, when on, adds a credit limit and the dues list with reminders.

**Approvals.** One rule everywhere: someone without the approve permission can prepare the entry, and it takes effect when someone with the permission approves it.

| Entry | Needs approval when | Permission |
|---|---|---|
| Sale | Total discount is over the business's limit (starts at 10%). Lowering the price below the product's selling price counts as discount. | `sales.approve_discount` |
| Sale | The customer would pass their credit limit | `sales.approve_credit` (new) |
| Purchase bill, order, return | The person lacks the permission | `purchases.approve` |
| Stock adjustment | The person lacks the permission | `stock.approve` |

An owner working alone never sees an approval step.

## 7. Tax on Phase 2 bills

**Covered:** ordinary sales and purchases inside India.

- **GST-registered business:** a tax invoice with the rate set on each product. Same state: CGST and SGST (UTGST in union territories that use it). Different state: IGST. The place of supply starts as the customer's state and can be changed; a walk-in customer uses the business's state.
- **Composition business:** only a bill of supply, no tax shown, with the required declaration printed.
- **Unregistered business:** a plain "Invoice" with no GST and no GSTIN.
- A registered business bills exempt goods with a bill of supply.
- A product with **no** GST rate set cannot go on a tax invoice until someone sets it (0% is a valid choice). The app never assumes a rate.

**How it is calculated**

1. Line value = quantity × rate, less the line discount. A discount on the whole bill is shared across lines by value, before tax.
2. CGST and SGST are each half the rate, each rounded to the paisa, so they are always equal. IGST is rounded once.
3. When prices include tax, the taxable value is the price minus those taxes, so a ₹10 item still totals ₹10.
4. The bill total is rounded to the nearest rupee, with the difference shown as *Round off*. This can be switched off.
5. The server's figures are the ones saved. The screen shows the same sums while typing, and both are tested against one shared set of cases.

**Refused, with a clear message, until Phase 4:** exports, sales to SEZ units, reverse charge, goods with compensation cess, and TDS/TCS. The app will not print a tax invoice for these, because it would be wrong.

The old app's totals function is run on the same cases as a cross-check. Where rule 2 gives a different paisa, the difference is listed and explained. **An accountant should look at sample bills before a real business issues them.**

## 8. Screens

The billing screen is where staff spend their day, so it is designed first:

```
┌ New invoice ─────────────────────────────── INV/26-27/0042 (next) ┐
│ Customer [ Walk-in                ▾]   Date [25-12-2026]          │
│ ┌ Scan a barcode or type a product name ───────────────── F2 ┐   │
│ │ Product          Qty    Rate    Disc    GST      Amount      │  │
│ │ (columns come from the business's own bill layout)           │  │
│ └──────────────────────────────────────────────────────────────┘  │
│ Notes                              Taxable            1,016.94    │
│                                    CGST + SGST          183.06    │
│                                    TOTAL            ₹ 1,200.00    │
│ [Save draft]  [Preview]                    [Take payment  F9]     │
└───────────────────────────────────────────────────────────────────┘
```

- **Fast search:** by name, code, barcode, brand and the industry's searchable fields (part number, vehicle and so on). A scanned barcode adds the item at once; scanning it again raises the quantity.
- **Keyboard only:** F2 search, F4 customer, F9 payment, Ctrl+Enter save and print, Esc back. A help panel lists them. On a phone, lines become cards and the total stays at the bottom.
- **Payment window:** amount split over methods, change due, balance on credit, then *Save and print*.
- A new customer or product can be added without leaving the bill.
- The unfinished bill survives a page reload on that device and is cleared at sign-out.

Other screens: products (list, form, history), stock (levels, low stock, adjustments), customers and suppliers (list, form, ledger), sales and purchases (one list each with a type filter, and a document page showing its links, payments and prints), payments, approvals, dues, import. All are in English and Tamil. Purchase price, cost and stock value are left out of the server's reply for anyone without `products.see_purchase_price`.

## 9. Bringing in existing data

**From the old app** (its backup `.json` file)

1. Upload. The file is checked and the business inside it chosen, if it holds several.
2. A preview shows counts and every problem (missing state, duplicate code, unknown unit) **before anything is saved**.
3. On confirm: customers, suppliers, products, current stock as opening stock, and unpaid amounts invoice by invoice.
4. Old invoices come in as **read-only history** with their original numbers and figures. They are not recalculated and do not move stock again.
5. The end report compares totals in the file with totals in the app. Running the same file again adds nothing twice.

The old app allows four category levels; levels below the second are joined into the subcategory name. Not brought in: expenses, cash book, bank statements, recurring invoices and settings. The report says so.

**From CSV:** products, customers and suppliers, with a sample file and the same preview.

## 10. Order of work

Four parts, each usable and tested before the next. Each gets its own plan.

1. **Products, customers, suppliers, stock**, with CSV import.
2. **Selling:** the document engine, tax, billing screen, payments, printing, returns, ledgers.
3. **Buying:** orders, receipts, bills, returns, supplier payments.
4. **Old app import, dues and reminders**, then the full check.

The Node.js service is still not needed: PDFs run in Laravel's queue.

## 11. Testing and "done when"

Every new route joins the existing tenant-isolation and permission tests. In addition:

1. Two businesses with the same product codes and customer names never see each other's data, including in search, PDFs, images and imports.
2. Fifty bills saved at the same moment get fifty different numbers without a gap, and stock and balances match the ledgers.
3. The same save sent twice makes one bill.
4. The tax cases pass on server and screen: same state, other state, union territory, inclusive, exclusive, mixed rates, discounts, composition, unregistered, exempt.
5. Quotation → order → two part deliveries → invoice → part payment → part return ends with the right stock and balance. The matching purchase chain does too.
6. After any mix of actions, including cancellations, recomputing both ledgers gives exactly the running totals.
7. A cashier can bill and take payment, but cannot see purchase prices, give a discount over the limit or cancel a bill.
8. A Tamil A4 bill and an 80 mm receipt are checked by eye, and match the preview.
9. The five main industries each show their own fields and bill columns on real bills.
10. With 20,000 products and 100,000 bills in one business, product search answers within 200 ms and saving a bill within 1 second on the development machine.
11. A sample backup from the old app imports with matching totals.
12. A bill can be completed with the keyboard alone, and on a phone.

## 12. Decisions for the owner

These are my choices. The first three are hard to change once real bills exist.

1. **Issued bills cannot be edited;** a mistake is corrected by cancelling and re-making the bill with a new number. This protects the GST record. The alternative is to allow edits on the same day, with a log.
2. **Weighted average cost** for stock value and profit, rather than first-in-first-out.
3. **Numbers include the financial year** when they restart each April.
4. **Selling below zero stock is allowed with a warning.**
5. **Discount limit starts at 10%.**
6. **Bill totals are rounded to the nearest rupee.**
7. **Old invoices are imported as read-only history.**
8. **CSV import is added** although it was not in the request, because a shop with thousands of products cannot type them in.

## 13. Left to the builder

Exact columns and indexes, the way Chromium is called from Laravel, the look of screens and bill layouts within the existing design system, and the wording of messages.
