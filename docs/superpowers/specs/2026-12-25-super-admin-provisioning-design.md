# Super Admin provisioning: design

Date: 2026-12-25. Approved in conversation the same day.

## Why

A Super Admin (a platform administrator) sets a business up completely before its owner first signs in: who they are, what trade they are in, which modules they may use, who the owner is and what they have subscribed to. A business gets only the modules it is given. Until a Super Admin activates it, nobody can use it.

## Goals

- One wizard: Business, Industry, Modules, Owner, Subscription, Review.
- A life cycle: draft, pending, active, suspended, archived, with subscriptions that start, expire and renew.
- Module, permission, subscription and membership checks on the server, on every request.
- One sign-in for a person who works in several businesses.
- The 14 acceptance checks of the brief as automated tests.

## Not goals

- Working screens for billing, purchases, payments and the industry modules that do not exist yet. They can be assigned; they are marked "Not built yet".
- Taking payment for subscriptions.
- Multi-factor sign-in for business users. Administrators have it, and it stays compulsory for them outside development.

## What must not happen

- A password is stored readable, shown to an administrator, or sent to anyone.
- A business opens because the browser named its id.
- Turning a module off deletes records.
- Changing one business changes the industry template, or the other way round.

## Approaches considered

1. **Extend the present tenant, module and role tables (chosen).** The isolation rules, module engine and audit log exist and are tested. Only what is missing is added: memberships, subscriptions, limits and invitations.
2. **A separate provisioning service that copies into the tenant tables on activation.** Clean separation, but every rule for modules, roles and GST would exist twice, and the brief forbids duplicate systems.
3. **Keep one business per user and allow the same email twice.** Least work, but the person would have several passwords and no way to choose a business.

## Decisions

### People and businesses

- `users` holds people for the whole platform. `tenant_user_memberships` links a person to a business, with a status of `active` or `inactive`. Business records point at the membership (`tenant_id, user_id`), so a record can never name a person who is not in that business.
- Inside a business the `User` model shows only its members. Without a business it shows nobody. Reading across businesses stays in `Identity/IdentityLookup` and `Platform/`.
- A person may have a login ID (`^[a-z][a-z0-9._-]{3,31}$`), an email and a mobile number. Any of them signs in.
- The chosen business is kept in the session. Every request checks the membership again. With one usable membership it is chosen without asking. With several and none chosen the answer is `409 choose_business`.
- The administrator of a business may not change the name, email, mobile, login ID or password of a person who also belongs to another business. Only that person can.

### Status and access

- `tenants.status`: `draft`, `pending`, `active`, `suspended`, `archived`. On trial, expired and not started are worked out from the subscription, never stored, so they take effect on the day without a job having to run.
- `BusinessAccess::problem()` is the only judge of whether a business may be used. Sign-in, the business selector, the middleware and queued work all ask it.
- Codes: `business_not_active`, `tenant_suspended`, `business_archived`, `subscription_not_started`, `trial_ended`, `subscription_expired`.
- Suspending or archiving also ends the sessions of people who have no other usable business.
- An archived business keeps its records. It can be restored to suspended, and then reactivated.

### Subscriptions and limits

- `subscriptions`: plan, start date, trial days, trial end, expiry date, one current per business. Renewing adds a row, so the history stays.
- Access ends after `ends_on`, or after `trial_ends_on` when there is no expiry date. Both days are included, in the business's own time zone. With neither, there is no end.
- `subscription_limits` holds one row for each limit: `users`, `storage_mb`, `products`, `customers`. They are copied from the plan and can be changed for one business. No value means no limit.
- `LimitGuard` checks a limit inside the transaction that adds the record, behind a lock on the business.
- Lowering a limit below present use deletes and blocks nothing that exists. It stops additions.

### Modules

- Only a Super Admin assigns modules. Owners see a read-only list.
- Dashboard, Users & Roles and Settings are always on. Everything else can be switched off.
- Choosing an industry fills in its recommended modules. After that the business has its own list; the template is only read again when the industry is changed or the administrator resets it.
- Each module lists the modules it needs. The server refuses a list with a need missing and names both modules. The wizard switches needs on for you and says so.
- Every route of a module is guarded by its permission, and a permission of a module that is off does not exist. Records are kept and come back when the module does.
- `modules.is_built` is false for a module that has no working screens.

### Owner and staff

- Activation creates the owner's invitation and emails a one-time link. The link lasts 72 hours by default, works once and is stored only as a SHA-256 hash. Sending it again cancels the earlier link.
- A new person chooses a password. A person who already has a sign-in proves it with their password.
- A Super Admin never sees the link. In development mail goes to the log.
- Staff with an email are invited the same way. Staff with only a mobile number get a temporary password from their own manager, which they must change at first sign-in.
- Roles come from templates: Owner, Manager, Billing Operator, Cashier, Salesperson, Inventory Manager, Accountant, Installation Manager, Technician, and custom roles.
- Data access: a role may be limited to records its holder created. Products, stock and settings are shared by nature; customers and suppliers carry the creator and respect it.

### Public sign-up

The form stays, without a password. It creates a pending business with the industry's recommended modules and a prepared owner invitation, and answers "we will email you". A Super Admin may change anything and then activate it. Sign-up can be closed in Platform settings.

### Platform settings

Only settings that change something: sign-up open, invitation hours, days before expiry to warn, support email and phone shown to a blocked business.

### Backups

`backup:database` writes a compressed dump each night and keeps 14. The README says how to restore one. Copying them off the machine is a deployment step.

## Names kept

The brief suggests table names. Where a table already does the job its name stays: `business_profiles` is part of `tenants`, `industry_templates` is `industries`, `industry_template_modules` is `industry_modules`, `permissions` is `module_permissions`, `user_role_assignments` is `user_roles`, `audit_logs` is `audit_logs` with `platform_audit_logs`.

## Left to the builder

Layout inside the existing visual style, wording, and how the wizard saves (each step saves the draft).
