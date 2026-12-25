<?php

namespace App\Modules\Access;

/** Roles every new business starts with. "*" stands for everything. */
class RoleTemplates
{
    public const ALL = [
        'owner' => ['Owner', 'உரிமையாளர்', ['*']],
        'administrator' => ['Administrator', 'நிர்வாகி', ['*']],
        'manager' => ['Manager', 'மேலாளர்', ['products.*', 'stock.*', 'customers.*', 'suppliers.*', 'purchases.*', 'sales.*', 'payments.*', 'reports.view', 'users.view', 'settings.view', 'counter_pos.*', 'combos.*', 'addons.*', 'wastage.*', 'ingredients.*', 'warranty.*', 'installation.*', 'project_quotes.*', 'stock_transfer.*', 'eway_bill.*']],
        'cashier' => ['Cashier', 'காசாளர்', ['products.view', 'customers.view', 'customers.create', 'sales.view', 'sales.create', 'payments.view', 'payments.create', 'counter_pos.*']],
        'billing_operator' => ['Billing Operator', 'பில்லிங் ஆபரேட்டர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'sales.view', 'sales.create', 'sales.edit', 'payments.view', 'payments.create', 'counter_pos.*', 'project_quotes.view', 'project_quotes.create', 'eway_bill.view', 'eway_bill.create']],
        'inventory_manager' => ['Inventory Manager', 'இருப்பு மேலாளர்', ['products.*', 'stock.*', 'suppliers.*', 'purchases.view', 'purchases.create', 'purchases.edit', 'combos.*', 'addons.*', 'wastage.*', 'ingredients.*', 'stock_transfer.*']],
        'accountant' => ['Accountant', 'கணக்காளர்', ['products.view', 'products.see_purchase_price', 'customers.view', 'suppliers.view', 'purchases.view', 'sales.view', 'payments.*', 'reports.*', 'eway_bill.view']],
        'salesperson' => ['Salesperson', 'விற்பனையாளர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'sales.view', 'sales.create', 'project_quotes.view', 'project_quotes.create']],
    ];
}
