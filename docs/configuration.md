# Industries, modules and fields

How one application behaves differently for each kind of business, and how to change it.

## The four parts

- **Capability:** something the software can do, written in code (`CapabilityRegistry.php`): scan barcodes, track batches.
- **Module:** what an owner switches on. It turns on capabilities and brings its own fields, bill columns, menu entries,
  permissions and home-screen panels. It may need other modules, or a GSTIN.
- **Industry:** a starting set: modules that are on, modules that are offered, bill columns for each document, and panels.
- **Field:** one thing to fill in on a product, customer, supplier, bill or bill line.

Nothing in the code asks which industry a business is. Code asks whether a *capability* is on.

## What a business gets

`ConfigResolver` works it out. A module is on when all of these hold:

1. it is available on the platform;
2. it is a core module, or the business has it on **and** the business's plan includes it;
3. the business has a GSTIN, if the module needs one;
4. every module it needs is on as well.

Fields, columns, menu and panels come from the modules that are on. The owner's own changes go on top: names, hidden or
required fields, extra fields, columns and their order. Switching a module off hides its fields and never deletes data.
The result is kept until something changes; `config_version` on the business and the catalogue version decide that.

The app reads it from `GET /api/v1/tenant/config`.

## Changing it without a developer

In the console:

| To do this | Go to |
|---|---|
| Add or edit an industry, with a live preview of its bill and form | Industries |
| Add a field to a module, or edit a module | Modules and fields |
| Limit which modules a plan includes | Plans |
| Switch a module for one business | Businesses, then the business |

A new or changed industry applies to businesses that register afterwards. *Offer to existing* adds modules an existing
business does not have yet; it never switches anything off. A **new field**, or a change to one, reaches every business
that has the module on, straight away. The kind of answer a field takes cannot change once saved.

## Changing it in code

`backend/database/catalogue/` holds the starting set: `modules.php`, `industries.php`, `states.php`.
`php artisan db:seed --force` loads what is new and keeps edits made in the console.

A new *ability* needs code:

1. Add it to `CapabilityRegistry::ALL`.
2. Guard its routes with the `capability:<key>` middleware.
3. Add a module in `modules.php` that switches it on, with English and Tamil names.
4. Give its screen a place in `frontend/apps/tenant/src/screenRegistry.ts`. A menu entry whose screen is not there yet
   is left out of the menu; this is how modules of later phases stay out of sight.

Never compare an industry's key, in PHP or in the frontend. A test fails if the frontend does.

## Who may do what

Each module lists its permissions (`products.view`, `products.edit` and so on). Roles hold permissions, and a role shows
only those of modules that are on. The owner's role always has all of them. The server checks every request; the app hides
what a person may not use, but that is convenience, not protection.
