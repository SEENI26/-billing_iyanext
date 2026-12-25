<?php

namespace App\Modules\Access;

/** Roles every new business starts with. "*" stands for everything. */
class RoleTemplates
{
    public const ALL = [
        'owner' => ['Owner', 'உரிமையாளர்', ['*']],
        'administrator' => ['Administrator', 'நிர்வாகி', ['*']],
        'manager' => ['Manager', 'மேலாளர்', ['products.*', 'stock.*', 'customers.*', 'suppliers.*', 'purchases.*', 'sales.*', 'payments.*', 'reports.view', 'users.view', 'settings.view', 'counter_pos.*', 'combos.*', 'addons.*', 'wastage.*', 'ingredients.*', 'warranty.*', 'installation.*', 'project_quotes.*', 'stock_transfer.*', 'eway_bill.*', 'quotations.*', 'sales_orders.*', 'gst_reports.view', 'site_survey.*', 'solar_system_builder.*', 'service_management.*', 'amc.*', 'service_repairs.*']],
        'cashier' => ['Cashier', 'காசாளர்', ['products.view', 'customers.view', 'customers.create', 'sales.view', 'sales.create', 'payments.view', 'payments.create', 'counter_pos.*']],
        'billing_operator' => ['Billing Operator', 'பில்லிங் ஆபரேட்டர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'sales.view', 'sales.create', 'sales.edit', 'payments.view', 'payments.create', 'counter_pos.*', 'project_quotes.view', 'project_quotes.create', 'quotations.view', 'quotations.create', 'sales_orders.view', 'sales_orders.create', 'eway_bill.view', 'eway_bill.create']],
        'inventory_manager' => ['Inventory Manager', 'இருப்பு மேலாளர்', ['products.*', 'stock.*', 'suppliers.*', 'purchases.view', 'purchases.create', 'purchases.edit', 'combos.*', 'addons.*', 'wastage.*', 'ingredients.*', 'stock_transfer.*']],
        'accountant' => ['Accountant', 'கணக்காளர்', ['products.view', 'products.see_purchase_price', 'customers.view', 'suppliers.view', 'purchases.view', 'sales.view', 'payments.*', 'accounts.*', 'reports.*', 'gst_reports.view', 'eway_bill.view']],
        'salesperson' => ['Salesperson', 'விற்பனையாளர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'sales.view', 'sales.create', 'project_quotes.view', 'project_quotes.create', 'quotations.view', 'quotations.create', 'sales_orders.view', 'sales_orders.create', 'site_survey.view', 'site_survey.create', 'solar_system_builder.view', 'solar_system_builder.create']],
        'installation_manager' => ['Installation Manager', 'நிறுவல் மேலாளர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'project_quotes.view', 'sales_orders.view', 'site_survey.*', 'solar_system_builder.*', 'installation.*', 'warranty.*', 'service_management.*', 'amc.*', 'service_repairs.*']],
        'technician' => ['Technician', 'தொழில்நுட்பப் பணியாளர்', ['products.view', 'site_survey.view', 'site_survey.create', 'site_survey.edit', 'installation.view', 'installation.edit', 'warranty.view', 'service_management.view', 'service_management.edit', 'amc.view', 'service_repairs.view', 'service_repairs.edit']],
    ];
}
