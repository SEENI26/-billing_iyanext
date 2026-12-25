<?php

namespace App\Modules\IndustryConfig;

/** Behaviour that exists in code. Modules switch these on; see spec section 6. */
class CapabilityRegistry
{
    public const ALL = [
        'barcode' => 'Scan and print barcodes',
        'batch_expiry' => 'Track batches and expiry dates',
        'serial_tracking' => 'Track each unit by serial number',
        'warranty' => 'Warranty periods and claims',
        'variants' => 'Products with variants such as size and flavour',
        'pack_units' => 'Sell by pack and by piece',
        'price_tiers' => 'Different prices for retail and wholesale',
        'weighed_sale' => 'Sell by weight',
        'pos_counter' => 'Fast counter billing screen',
        'thermal_print' => 'Print 58 mm and 80 mm receipts',
        'combos' => 'Sell several products as one',
        'addons' => 'Toppings and add-ons on a line',
        'wastage' => 'Record wasted stock',
        'ingredients' => 'Ingredients used by a product',
        'vehicle_fit' => 'Look up parts by vehicle',
        'part_numbers' => 'OEM and aftermarket part numbers',
        'tech_specs' => 'Technical specifications',
        'installation' => 'Installation and service jobs',
        'project_quotes' => 'Project-based quotations',
        'customer_credit' => 'Credit limits and dues',
        'stock_transfer' => 'Several locations and transfers',
        'medicine' => 'Medicine details',
        'eway_bill' => 'E-Way Bills through an authorised provider',
        'e_invoice' => 'E-invoices (IRN) through an authorised provider',
    ];
}
