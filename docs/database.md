# Database

MySQL 8.4, one database for all businesses. `php scripts/db-docs.php` rewrites the table list below; edit only this part.

## How businesses are kept apart

1. **In the tables.** Everything a business owns has a required `tenant_id` and a unique `(tenant_id, id)`. Links between
   such tables use both columns, so MySQL itself refuses a row that points into another business.
2. **In the code.** Their models use `BelongsToTenant`: every query is limited to the current business, and a query with
   no business set stops with an error instead of returning everything.
3. **In the requests.** The business comes from the signed-in person, never from the request.

## Who connects

- `iyanext_app`, used by the application: read and write rows only.
- `iyanext_migrator`, used for migrations: may change tables.

## What is where

- **Shared lists:** states, plans, industries, modules and what belongs to them, field_definitions
- **A business:** tenants, users, roles, user_roles, login_events, audit_logs, and everything starting with `tenant_`
- **What a business deals in:** products, product_categories, brands, units, product_suppliers, customers, suppliers
- **Stock:** stock_movements (what happened, never changed), stock_balances (the running total), stock_adjustments and
  their lines, locations. One location per business for now
- **Lists brought in:** import_runs
- **Running the platform:** platform_admins, platform_sessions, platform_audit_logs, platform_settings, support_sessions
- **Laravel's own:** sessions, cache, jobs, password_reset_tokens, migrations

Audit entries can be added but the application's models refuse to change or delete them. Passwords are hashed, and
authenticator secrets are encrypted. Times are stored in UTC.

Quantities have 3 decimals, prices 4 and the average cost 6. They are handled as text and exact decimals, never as
floating-point numbers. Fields that only some industries or owners use are in the `attributes` JSON column. Stock changes only
through `StockService`, which writes the movement and the balance together.

## Tables

<!-- Below this line: written by scripts/db-docs.php -->

### audit_logs

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| actor_type | enum('user','platform','system') | no |
| actor_id | bigint unsigned | yes |
| actor_name | varchar(255) | yes |
| action | varchar(80) | no |
| entity_type | varchar(60) | yes |
| entity_id | bigint unsigned | yes |
| before | json | yes |
| after | json | yes |
| ip_address | varchar(45) | yes |
| created_at | timestamp | no |

- Unique: tenant_id, id
- Index: tenant_id, created_at
- Points to: tenant_id → tenants (id)

### brands

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(100) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, name
- Points to: tenant_id → tenants (id)

### cache

| Column | Type | Empty allowed |
|---|---|---|
| key | varchar(255) | no |
| value | mediumtext | no |
| expiration | bigint | no |

- Index: expiration

### cache_locks

| Column | Type | Empty allowed |
|---|---|---|
| key | varchar(255) | no |
| owner | varchar(255) | no |
| expiration | bigint | no |

- Index: expiration

### capabilities

| Column | Type | Empty allowed |
|---|---|---|
| key | varchar(60) | no |
| description | varchar(255) | no |


### customers

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(200) | no |
| mobile | varchar(10) | yes |
| gstin | varchar(15) | yes |
| billing_address | varchar(500) | yes |
| shipping_address | varchar(500) | yes |
| state_code | char(2) | yes |
| pin_code | char(6) | yes |
| attributes | json | no |
| search_text | varchar(700) | no |
| is_active | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id
- Index: tenant_id, gstin; tenant_id, is_active, name; tenant_id, mobile
- Points to: tenant_id → tenants (id)

### failed_jobs

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| uuid | varchar(255) | no |
| connection | varchar(255) | no |
| queue | varchar(255) | no |
| payload | longtext | no |
| exception | longtext | no |
| failed_at | timestamp | no |

- Unique: uuid
- Index: connection, queue, failed_at

### field_definitions

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| entity | varchar(30) | no |
| key | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| type | enum('text','number','decimal','date','boolean','select','multiselect') | no |
| options | json | yes |
| rules | json | yes |
| unit | varchar(20) | yes |
| is_required | tinyint(1) | no |
| is_locked | tinyint(1) | no |
| is_searchable | tinyint(1) | no |
| show_in_list | tinyint(1) | no |
| storage | enum('column','attribute') | no |
| permission | varchar(120) | yes |
| sort_order | smallint unsigned | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: entity, key
- Index: module_id
- Points to: module_id → modules (id)

### import_runs

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| user_id | bigint unsigned | no |
| kind | varchar(20) | no |
| status | enum('checking','ready','importing','done','failed') | no |
| file_path | varchar(255) | no |
| file_name | varchar(255) | no |
| ignored | json | no |
| total | int unsigned | no |
| position | int unsigned | no |
| new_count | int unsigned | no |
| exists_count | int unsigned | no |
| problems | json | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id
- Index: tenant_id, user_id, id
- Points to: tenant_id → tenants (id); tenant_id, user_id → tenant_user_memberships (tenant_id, user_id)

### industries

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| key | varchar(60) | no |
| name | varchar(255) | no |
| name_ta | varchar(255) | no |
| summary | varchar(255) | no |
| summary_ta | varchar(255) | no |
| icon | varchar(40) | no |
| sort_order | smallint unsigned | no |
| is_active | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: key

### industry_dashboard_layouts

| Column | Type | Empty allowed |
|---|---|---|
| industry_id | bigint unsigned | no |
| widgets | json | no |

- Points to: industry_id → industries (id)

### industry_document_layouts

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| industry_id | bigint unsigned | no |
| document_type | varchar(40) | no |
| columns | json | no |

- Unique: industry_id, document_type
- Points to: industry_id → industries (id)

### industry_modules

| Column | Type | Empty allowed |
|---|---|---|
| industry_id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| on_by_default | tinyint(1) | no |

- Index: module_id
- Points to: industry_id → industries (id); module_id → modules (id)

### invitations

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(255) | no |
| email | varchar(255) | no |
| mobile | varchar(10) | yes |
| login_id | varchar(32) | yes |
| language | varchar(2) | no |
| is_owner | tinyint(1) | no |
| role_id | bigint unsigned | yes |
| token_hash | char(64) | yes |
| expires_at | timestamp | yes |
| sent_at | timestamp | yes |
| accepted_at | timestamp | yes |
| revoked_at | timestamp | yes |
| user_id | bigint unsigned | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; token_hash
- Index: tenant_id, role_id; tenant_id, email; tenant_id, user_id
- Points to: tenant_id, role_id → roles (tenant_id, id); tenant_id → tenants (id); tenant_id, user_id → tenant_user_memberships (tenant_id, user_id)

### job_batches

| Column | Type | Empty allowed |
|---|---|---|
| id | varchar(255) | no |
| name | varchar(255) | no |
| total_jobs | int | no |
| pending_jobs | int | no |
| failed_jobs | int | no |
| failed_job_ids | longtext | no |
| options | mediumtext | yes |
| cancelled_at | int | yes |
| created_at | int | no |
| finished_at | int | yes |


### jobs

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| queue | varchar(255) | no |
| payload | longtext | no |
| attempts | smallint unsigned | no |
| reserved_at | int unsigned | yes |
| available_at | int unsigned | no |
| created_at | int unsigned | no |

- Index: queue

### locations

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(100) | no |
| is_default | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, name
- Points to: tenant_id → tenants (id)

### login_events

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| user_id | bigint unsigned | no |
| outcome | enum('success','failed','locked') | no |
| ip_address | varchar(45) | yes |
| user_agent | varchar(500) | yes |
| created_at | timestamp | yes |

- Unique: tenant_id, id
- Index: tenant_id, created_at; tenant_id, user_id
- Points to: tenant_id → tenants (id); tenant_id, user_id → tenant_user_memberships (tenant_id, user_id)

### menu_entries

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| screen | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| group | varchar(40) | no |
| icon | varchar(40) | no |
| permission | varchar(120) | yes |
| sort_order | smallint unsigned | no |

- Unique: screen
- Index: module_id
- Points to: module_id → modules (id)

### migrations

| Column | Type | Empty allowed |
|---|---|---|
| id | int unsigned | no |
| migration | varchar(255) | no |
| batch | int | no |


### module_capabilities

| Column | Type | Empty allowed |
|---|---|---|
| module_id | bigint unsigned | no |
| capability_key | varchar(60) | no |

- Index: capability_key
- Points to: capability_key → capabilities (key); module_id → modules (id)

### module_columns

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| key | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| is_numeric | tinyint(1) | no |

- Unique: key
- Index: module_id
- Points to: module_id → modules (id)

### module_dependencies

| Column | Type | Empty allowed |
|---|---|---|
| module_id | bigint unsigned | no |
| depends_on_id | bigint unsigned | no |

- Index: depends_on_id
- Points to: depends_on_id → modules (id); module_id → modules (id)

### module_permissions

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| action | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| is_special | tinyint(1) | no |

- Unique: module_id, action
- Points to: module_id → modules (id)

### module_widgets

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| key | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| permission | varchar(120) | yes |
| is_standard | tinyint(1) | no |

- Unique: key
- Index: module_id
- Points to: module_id → modules (id)

### modules

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| key | varchar(60) | no |
| name | varchar(255) | no |
| name_ta | varchar(255) | no |
| description | varchar(500) | no |
| description_ta | varchar(500) | no |
| group | varchar(40) | no |
| is_core | tinyint(1) | no |
| requires_gstin | tinyint(1) | no |
| is_active | tinyint(1) | no |
| is_built | tinyint(1) | no |
| sort_order | smallint unsigned | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: key

### password_reset_tokens

| Column | Type | Empty allowed |
|---|---|---|
| email | varchar(255) | no |
| token | varchar(255) | no |
| created_at | timestamp | yes |


### plan_modules

| Column | Type | Empty allowed |
|---|---|---|
| plan_id | bigint unsigned | no |
| module_id | bigint unsigned | no |

- Index: module_id
- Points to: module_id → modules (id); plan_id → plans (id)

### plans

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| key | varchar(60) | no |
| name | varchar(255) | no |
| trial_days | smallint unsigned | no |
| user_limit | int unsigned | yes |
| storage_limit_mb | int unsigned | yes |
| product_limit | int unsigned | yes |
| customer_limit | int unsigned | yes |
| includes_all_modules | tinyint(1) | no |
| is_default | tinyint(1) | no |
| is_active | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: key

### platform_admins

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| name | varchar(255) | no |
| email | varchar(255) | no |
| password | varchar(255) | no |
| is_active | tinyint(1) | no |
| totp_secret | text | yes |
| totp_confirmed_at | timestamp | yes |
| totp_last_step | bigint unsigned | yes |
| last_login_at | timestamp | yes |
| remember_token | varchar(100) | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: email

### platform_audit_logs

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| actor_id | bigint unsigned | yes |
| actor_name | varchar(255) | yes |
| action | varchar(80) | no |
| entity_type | varchar(60) | yes |
| entity_id | bigint unsigned | yes |
| before | json | yes |
| after | json | yes |
| ip_address | varchar(45) | yes |
| created_at | timestamp | no |
| about_business_id | bigint unsigned | yes |

- Index: about_business_id; created_at

### platform_sessions

| Column | Type | Empty allowed |
|---|---|---|
| id | varchar(255) | no |
| user_id | bigint unsigned | yes |
| ip_address | varchar(45) | yes |
| user_agent | text | yes |
| payload | longtext | no |
| last_activity | int | no |

- Index: last_activity; user_id

### platform_settings

| Column | Type | Empty allowed |
|---|---|---|
| key | varchar(100) | no |
| value | json | no |
| updated_at | timestamp | yes |


### product_categories

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| parent_id | bigint unsigned | yes |
| name | varchar(100) | no |
| parent_key | bigint unsigned | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, parent_key, name
- Index: tenant_id, parent_id
- Points to: tenant_id, parent_id → product_categories (tenant_id, id); tenant_id → tenants (id)

### product_suppliers

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| product_id | bigint unsigned | no |
| supplier_id | bigint unsigned | no |
| supplier_code | varchar(60) | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, product_id, supplier_id
- Index: tenant_id, supplier_id
- Points to: tenant_id, product_id → products (tenant_id, id); tenant_id, supplier_id → suppliers (tenant_id, id); tenant_id → tenants (id)

### products

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(200) | no |
| code | varchar(60) | yes |
| barcode | varchar(60) | yes |
| category_id | bigint unsigned | yes |
| subcategory_id | bigint unsigned | yes |
| brand_id | bigint unsigned | yes |
| unit_id | bigint unsigned | no |
| is_service | tinyint(1) | no |
| hsn_sac | varchar(8) | yes |
| gst_rate | decimal(5,2) | yes |
| purchase_price | decimal(14,4) | yes |
| selling_price | decimal(14,4) | no |
| mrp | decimal(14,4) | yes |
| min_stock | decimal(14,3) | yes |
| max_stock | decimal(14,3) | yes |
| image_path | varchar(255) | yes |
| attributes | json | no |
| search_text | varchar(1000) | no |
| is_active | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, code; tenant_id, id
- Index: tenant_id, brand_id; tenant_id, category_id; tenant_id, subcategory_id; tenant_id, barcode; tenant_id, is_active, name; tenant_id, unit_id
- Points to: tenant_id, brand_id → brands (tenant_id, id); tenant_id, category_id → product_categories (tenant_id, id); tenant_id, subcategory_id → product_categories (tenant_id, id); tenant_id → tenants (id); tenant_id, unit_id → units (tenant_id, id)

### roles

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| key | varchar(60) | no |
| name | varchar(100) | no |
| name_ta | varchar(100) | yes |
| is_owner | tinyint(1) | no |
| permissions | json | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, key
- Points to: tenant_id → tenants (id)

### sessions

| Column | Type | Empty allowed |
|---|---|---|
| id | varchar(255) | no |
| user_id | bigint unsigned | yes |
| ip_address | varchar(45) | yes |
| user_agent | text | yes |
| payload | longtext | no |
| last_activity | int | no |

- Index: last_activity; user_id

### states

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| gst_code | char(2) | no |
| name | varchar(255) | no |
| name_ta | varchar(255) | no |
| is_union_territory | tinyint(1) | no |

- Unique: gst_code

### stock_adjustment_lines

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| stock_adjustment_id | bigint unsigned | no |
| product_id | bigint unsigned | no |
| change | decimal(14,3) | no |
| counted | decimal(14,3) | yes |
| system_quantity | decimal(14,3) | no |

- Unique: tenant_id, id
- Index: tenant_id, product_id; tenant_id, stock_adjustment_id
- Points to: tenant_id, product_id → products (tenant_id, id); tenant_id, stock_adjustment_id → stock_adjustments (tenant_id, id); tenant_id → tenants (id)

### stock_adjustments

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| reason | varchar(20) | no |
| note | varchar(500) | yes |
| adjusted_on | date | no |
| status | enum('waiting','applied','rejected') | no |
| created_by | bigint unsigned | no |
| decided_by | bigint unsigned | yes |
| decided_at | timestamp | yes |
| decision_note | varchar(500) | yes |
| client_key | char(36) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, client_key; tenant_id, id
- Index: tenant_id, created_by; tenant_id, decided_by; tenant_id, status, id
- Points to: tenant_id, created_by → tenant_user_memberships (tenant_id, user_id); tenant_id, decided_by → tenant_user_memberships (tenant_id, user_id); tenant_id → tenants (id)

### stock_balances

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| location_id | bigint unsigned | no |
| product_id | bigint unsigned | no |
| quantity | decimal(14,3) | no |
| average_cost | decimal(18,6) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, location_id, product_id
- Index: tenant_id, product_id
- Points to: tenant_id, location_id → locations (tenant_id, id); tenant_id, product_id → products (tenant_id, id); tenant_id → tenants (id)

### stock_movements

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| location_id | bigint unsigned | no |
| product_id | bigint unsigned | no |
| kind | varchar(20) | no |
| quantity | decimal(14,3) | no |
| unit_cost | decimal(18,6) | no |
| balance_after | decimal(14,3) | no |
| average_after | decimal(18,6) | no |
| source_type | varchar(40) | no |
| source_id | bigint unsigned | no |
| reverses_id | bigint unsigned | yes |
| user_id | bigint unsigned | yes |
| happened_on | date | no |
| created_at | timestamp | no |

- Unique: tenant_id, id; tenant_id, reverses_id
- Index: tenant_id, location_id; tenant_id, product_id, id; tenant_id, source_type, source_id; tenant_id, user_id
- Points to: tenant_id, location_id → locations (tenant_id, id); tenant_id, product_id → products (tenant_id, id); tenant_id, reverses_id → stock_movements (tenant_id, id); tenant_id → tenants (id); tenant_id, user_id → tenant_user_memberships (tenant_id, user_id)

### subscription_limits

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| subscription_id | bigint unsigned | no |
| key | varchar(20) | no |
| value | int unsigned | yes |

- Unique: tenant_id, id; tenant_id, subscription_id, key
- Points to: tenant_id, subscription_id → subscriptions (tenant_id, id); tenant_id → tenants (id)

### subscriptions

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| plan_id | bigint unsigned | no |
| starts_on | date | yes |
| trial_days | smallint unsigned | no |
| trial_ends_on | date | yes |
| ends_on | date | yes |
| is_current | tinyint(1) | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, is_current
- Index: plan_id
- Points to: plan_id → plans (id); tenant_id → tenants (id)

### suppliers

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(200) | no |
| mobile | varchar(10) | yes |
| gstin | varchar(15) | yes |
| address | varchar(500) | yes |
| state_code | char(2) | yes |
| pin_code | char(6) | yes |
| attributes | json | no |
| search_text | varchar(700) | no |
| is_active | tinyint(1) | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id
- Index: tenant_id, gstin; tenant_id, is_active, name; tenant_id, mobile
- Points to: tenant_id → tenants (id)

### support_sessions

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| platform_admin_id | bigint unsigned | no |
| business_id | bigint unsigned | no |
| reason | varchar(500) | no |
| expires_at | timestamp | no |
| ended_at | timestamp | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Index: business_id; platform_admin_id
- Points to: business_id → tenants (id); platform_admin_id → platform_admins (id)

### tenant_custom_fields

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| entity | varchar(30) | no |
| key | varchar(60) | no |
| label | varchar(255) | no |
| label_ta | varchar(255) | no |
| type | enum('text','number','decimal','date','boolean','select','multiselect') | no |
| options | json | yes |
| is_required | tinyint(1) | no |
| is_hidden | tinyint(1) | no |
| sort_order | smallint unsigned | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, entity, key; tenant_id, id
- Points to: tenant_id → tenants (id)

### tenant_field_overrides

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| field_definition_id | bigint unsigned | no |
| is_hidden | tinyint(1) | no |
| is_required | tinyint(1) | yes |
| label | varchar(255) | yes |
| label_ta | varchar(255) | yes |
| sort_order | smallint unsigned | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, field_definition_id; tenant_id, id
- Index: field_definition_id
- Points to: field_definition_id → field_definitions (id); tenant_id → tenants (id)

### tenant_modules

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| module_id | bigint unsigned | no |
| enabled | tinyint(1) | no |
| set_by | enum('industry','owner','platform') | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, module_id
- Index: module_id
- Points to: module_id → modules (id); tenant_id → tenants (id)

### tenant_settings

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| group | varchar(60) | no |
| value | json | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, group; tenant_id, id
- Points to: tenant_id → tenants (id)

### tenant_user_memberships

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| user_id | bigint unsigned | no |
| status | enum('active','inactive') | no |
| last_login_at | timestamp | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, user_id
- Index: user_id
- Points to: tenant_id → tenants (id); user_id → users (id)

### tenants

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| public_code | varchar(20) | no |
| business_code | varchar(20) | no |
| business_name | varchar(255) | no |
| owner_name | varchar(255) | no |
| mobile | varchar(10) | no |
| email | varchar(255) | no |
| address | varchar(500) | no |
| state_id | bigint unsigned | no |
| district | varchar(100) | no |
| pin_code | char(6) | no |
| industry_id | bigint unsigned | yes |
| gst_status | enum('registered','composition','unregistered') | no |
| gstin | char(15) | yes |
| logo_path | varchar(255) | yes |
| signature_path | varchar(255) | yes |
| financial_year_start_month | tinyint unsigned | no |
| language | enum('en','ta') | no |
| timezone | varchar(64) | no |
| currency | char(3) | no |
| status | enum('draft','pending','active','suspended','archived') | no |
| created_via | enum('sign_up','platform') | no |
| activated_at | timestamp | yes |
| suspended_at | timestamp | yes |
| suspension_reason | varchar(500) | yes |
| archived_at | timestamp | yes |
| support_access_enabled | tinyint(1) | no |
| config_version | int unsigned | no |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: business_code; public_code
- Index: gstin; industry_id; state_id; status
- Points to: industry_id → industries (id); state_id → states (id)

### units

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| name | varchar(30) | no |
| gst_code | varchar(3) | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: tenant_id, id; tenant_id, name
- Points to: tenant_id → tenants (id)

### user_roles

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| tenant_id | bigint unsigned | no |
| user_id | bigint unsigned | no |
| role_id | bigint unsigned | no |

- Unique: tenant_id, id; tenant_id, user_id, role_id
- Index: tenant_id, role_id
- Points to: tenant_id, role_id → roles (tenant_id, id); tenant_id → tenants (id); tenant_id, user_id → tenant_user_memberships (tenant_id, user_id)

### users

| Column | Type | Empty allowed |
|---|---|---|
| id | bigint unsigned | no |
| name | varchar(255) | no |
| login_id | varchar(32) | yes |
| email | varchar(255) | yes |
| mobile | varchar(10) | yes |
| email_verified_at | timestamp | yes |
| password | varchar(255) | no |
| language | enum('en','ta') | no |
| must_change_password | tinyint(1) | no |
| remember_token | varchar(100) | yes |
| created_at | timestamp | yes |
| updated_at | timestamp | yes |

- Unique: email; login_id; mobile
