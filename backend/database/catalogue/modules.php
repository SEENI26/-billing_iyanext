<?php

/*
 * Starting configuration, loaded once per key. Edits made later in the
 * platform console are kept when this is loaded again.
 *
 * field:  [entity, key, English, Tamil, type, extra]
 * column: key => [English, Tamil, numeric?]
 * menu:   screen => [English, Tamil, group, icon, permission]
 * crud:   the standard view/create/edit/delete(/approve) permissions
 * built:  has working screens; the others say so wherever modules are chosen
 * standard: its dashboard figures show whenever it is on, in every industry
 */

$crud = ['view', 'create', 'edit', 'delete'];
$col = ['storage' => 'column'];
$locked = ['storage' => 'column', 'is_required' => true, 'is_locked' => true];
$options = fn (array $pairs) => ['options' => array_map(fn ($k, $v) => ['value' => $k, 'label' => $v[0], 'label_ta' => $v[1]], array_keys($pairs), $pairs)];

$stateList = array_map(fn ($s) => [$s[0], $s[1]], require __DIR__.'/states.php');
asort($stateList);
// PHP turns the key '33' into a number; a GST code is text.
$states = ['options' => array_map(fn ($code, $s) => ['value' => sprintf('%02d', $code), 'label' => $s[0], 'label_ta' => $s[1]], array_keys($stateList), $stateList)];
$pinCode = $col + ['rules' => ['regex' => '^[1-9][0-9]{5}$'], 'sort_order' => 45];

return [
    // ---- Always on ----
    'dashboard' => ['name' => ['Dashboard', 'முகப்பு'], 'about' => ['The first screen, with what needs attention.', 'கவனிக்க வேண்டியவற்றுடன் முதல் திரை.'], 'group' => 'core', 'core' => true, 'built' => true],

    // ---- Common: recommended for every industry ----
    'products' => [
        'name' => ['Products', 'பொருட்கள்'], 'about' => ['Your product list, prices and tax details.', 'பொருட்கள், விலை மற்றும் வரி விவரங்கள்.'], 'group' => 'products', 'standard' => true, 'built' => true,
        'permissions' => $crud, 'special' => ['see_purchase_price' => ['See purchase price', 'கொள்முதல் விலையைப் பார்க்க']],
        'menu' => ['products' => ['Products', 'பொருட்கள்', 'stock', 'package', 'products.view']],
        'fields' => [
            ['product', 'name', 'Product name', 'பொருளின் பெயர்', 'text', $locked + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 10]],
            ['product', 'code', 'Product code', 'பொருள் குறியீடு', 'text', $col + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 20]],
            ['product', 'unit', 'Unit', 'அலகு', 'text', $locked + ['sort_order' => 60]],
            ['product', 'is_service', 'Service (not stocked)', 'சேவை (இருப்பு இல்லை)', 'boolean', $col + ['sort_order' => 65]],
            ['product', 'hsn_sac', 'HSN / SAC code', 'HSN / SAC குறியீடு', 'text', $col + ['rules' => ['regex' => '^[0-9]{4,8}$'], 'sort_order' => 70]],
            ['product', 'gst_rate', 'GST rate', 'GST விகிதம்', 'decimal', $col + ['unit' => '%', 'rules' => ['min' => 0, 'max' => 100], 'sort_order' => 80]],
            ['product', 'purchase_price', 'Purchase price', 'கொள்முதல் விலை', 'decimal', $col + ['unit' => '₹', 'rules' => ['min' => 0], 'permission' => 'products.see_purchase_price', 'sort_order' => 90]],
            ['product', 'selling_price', 'Selling price', 'விற்பனை விலை', 'decimal', $locked + ['unit' => '₹', 'rules' => ['min' => 0], 'show_in_list' => true, 'sort_order' => 100]],
            ['product', 'mrp', 'MRP', 'அதிகபட்ச சில்லறை விலை', 'decimal', $col + ['unit' => '₹', 'rules' => ['min' => 0], 'sort_order' => 110]],
        ],
    ],
    'categories' => [
        'name' => ['Categories & Brands', 'வகைகள் & பிராண்டுகள்'], 'about' => ['Group products by category and brand.', 'பொருட்களை வகை மற்றும் பிராண்ட் வாரியாகப் பிரிக்க.'], 'group' => 'products', 'built' => true, 'needs' => ['products'],
        'fields' => [
            ['product', 'category', 'Category', 'வகை', 'text', $col + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 30]],
            ['product', 'subcategory', 'Subcategory', 'துணை வகை', 'text', $col + ['sort_order' => 40]],
            ['product', 'brand', 'Brand', 'பிராண்ட்', 'text', $col + ['is_searchable' => true, 'sort_order' => 50]],
        ],
    ],
    'stock' => [
        'name' => ['Stock', 'இருப்பு'], 'about' => ['What you have, what is low, and why it changed.', 'கையிருப்பு, குறைந்த இருப்பு மற்றும் மாற்றங்கள்.'], 'group' => 'stock', 'standard' => true, 'built' => true, 'needs' => ['products'],
        'permissions' => ['view', 'create', 'approve'], 'menu' => ['stock' => ['Stock', 'இருப்பு', 'stock', 'boxes', 'stock.view']],
        'widgets' => ['low_stock' => ['Low stock', 'குறைந்த இருப்பு', 'stock.view']],
        'fields' => [
            ['product', 'opening_stock', 'Opening stock', 'தொடக்க இருப்பு', 'decimal', $col + ['rules' => ['min' => 0], 'sort_order' => 120]],
            ['product', 'min_stock', 'Minimum stock', 'குறைந்தபட்ச இருப்பு', 'decimal', $col + ['rules' => ['min' => 0], 'sort_order' => 130]],
            ['product', 'max_stock', 'Maximum stock', 'அதிகபட்ச இருப்பு', 'decimal', $col + ['rules' => ['min' => 0], 'sort_order' => 140]],
        ],
    ],
    'customers' => [
        'name' => ['Customers', 'வாடிக்கையாளர்கள்'], 'about' => ['Customer details and history.', 'வாடிக்கையாளர் விவரங்கள் மற்றும் வரலாறு.'], 'group' => 'people', 'standard' => true, 'built' => true, 'permissions' => $crud,
        'menu' => ['customers' => ['Customers', 'வாடிக்கையாளர்கள்', 'people', 'users', 'customers.view']],
        'widgets' => ['total_customers' => ['Total customers', 'மொத்த வாடிக்கையாளர்கள்', 'customers.view']],
        'fields' => [
            ['customer', 'name', 'Customer name', 'வாடிக்கையாளர் பெயர்', 'text', $locked + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 10]],
            ['customer', 'mobile', 'Mobile number', 'கைபேசி எண்', 'text', $col + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 20]],
            ['customer', 'gstin', 'GSTIN', 'GSTIN', 'text', $col + ['sort_order' => 30]],
            ['customer', 'state_code', 'State', 'மாநிலம்', 'select', $col + $states + ['sort_order' => 35]],
            ['customer', 'pin_code', 'PIN code', 'அஞ்சல் குறியீடு', 'text', $pinCode],
            ['customer', 'billing_address', 'Billing address', 'பில்லிங் முகவரி', 'text', $col + ['sort_order' => 40]],
            ['customer', 'shipping_address', 'Shipping address', 'டெலிவரி முகவரி', 'text', $col + ['sort_order' => 50]],
        ],
    ],
    'suppliers' => [
        'name' => ['Suppliers', 'சப்ளையர்கள்'], 'about' => ['Who you buy from.', 'நீங்கள் வாங்கும் இடங்கள்.'], 'group' => 'people', 'standard' => true, 'built' => true, 'permissions' => $crud,
        'menu' => ['suppliers' => ['Suppliers', 'சப்ளையர்கள்', 'people', 'truck', 'suppliers.view']],
        'widgets' => ['total_suppliers' => ['Total suppliers', 'மொத்த சப்ளையர்கள்', 'suppliers.view']],
        'fields' => [
            ['supplier', 'name', 'Supplier name', 'சப்ளையர் பெயர்', 'text', $locked + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 10]],
            ['supplier', 'mobile', 'Mobile number', 'கைபேசி எண்', 'text', $col + ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 20]],
            ['supplier', 'gstin', 'GSTIN', 'GSTIN', 'text', $col + ['sort_order' => 30]],
            ['supplier', 'state_code', 'State', 'மாநிலம்', 'select', $col + $states + ['sort_order' => 35]],
            ['supplier', 'pin_code', 'PIN code', 'அஞ்சல் குறியீடு', 'text', $pinCode],
            ['supplier', 'address', 'Address', 'முகவரி', 'text', $col + ['sort_order' => 40]],
        ],
    ],
    'purchases' => [
        'name' => ['Purchases', 'கொள்முதல்'], 'about' => ['Purchase orders, bills and returns.', 'கொள்முதல் ஆர்டர்கள், பில்கள் மற்றும் திருப்பல்கள்.'], 'group' => 'buying', 'standard' => true, 'needs' => ['products', 'suppliers'], 'permissions' => [...$crud, 'approve'],
        'menu' => ['purchases' => ['Purchases', 'கொள்முதல்', 'buy', 'shopping-cart', 'purchases.view']],
        'widgets' => ['total_purchases' => ['Total purchases', 'மொத்த கொள்முதல்', 'purchases.view']],
    ],
    'sales' => [
        'name' => ['Sales & Billing', 'விற்பனை & பில்லிங்'], 'about' => ['Invoices, quotations, challans and returns.', 'இன்வாய்ஸ், விலைப்புள்ளி, சலான் மற்றும் திருப்பல்கள்.'], 'group' => 'selling', 'standard' => true, 'needs' => ['products', 'customers'], 'permissions' => $crud,
        'special' => ['approve_discount' => ['Approve extra discount', 'கூடுதல் தள்ளுபடியை அனுமதிக்க'], 'cancel' => ['Cancel invoices', 'இன்வாய்ஸை ரத்து செய்ய']],
        'menu' => ['sales' => ['Sales & Billing', 'விற்பனை & பில்லிங்', 'sell', 'receipt', 'sales.view']],
        'widgets' => ['today_sales' => ["Today's sales", 'இன்றைய விற்பனை', 'sales.view'], 'month_sales' => ['Monthly sales', 'மாத விற்பனை', 'sales.view'], 'recent_invoices' => ['Recent invoices', 'சமீபத்திய இன்வாய்ஸ்கள்', 'sales.view']],
        'columns' => ['product' => ['Product', 'பொருள்'], 'brand' => ['Brand', 'பிராண்ட்'], 'hsn' => ['HSN', 'HSN'], 'quantity' => ['Quantity', 'அளவு', true], 'mrp' => ['MRP', 'MRP', true], 'rate' => ['Rate', 'விலை', true], 'discount' => ['Discount', 'தள்ளுபடி', true], 'gst' => ['GST', 'GST', true], 'amount' => ['Amount', 'தொகை', true]],
    ],
    'payments' => [
        'name' => ['Payments', 'பணம் செலுத்துதல்'], 'about' => ['Money received and paid.', 'பெற்ற மற்றும் செலுத்திய பணம்.'], 'group' => 'accounts', 'needs' => ['customers', 'suppliers'], 'standard' => true, 'permissions' => $crud,
        'menu' => ['payments' => ['Payments', 'பணம் செலுத்துதல்', 'sell', 'wallet', 'payments.view']],
        'widgets' => ['outstanding' => ['Outstanding payments', 'நிலுவைத் தொகை', 'payments.view'], 'payment_summary' => ['Payment summary', 'கட்டணச் சுருக்கம்', 'payments.view']],
    ],
    'reports' => [
        'name' => ['Reports', 'அறிக்கைகள்'], 'about' => ['Sales, stock, GST and profit reports.', 'விற்பனை, இருப்பு, GST மற்றும் லாப அறிக்கைகள்.'], 'group' => 'accounts', 'standard' => true, 'permissions' => ['view'],
        'special' => ['financial' => ['See financial reports', 'நிதி அறிக்கைகளைப் பார்க்க']],
        'menu' => ['reports' => ['Reports', 'அறிக்கைகள்', 'manage', 'chart', 'reports.view']],
        'widgets' => ['gross_profit' => ['Gross profit', 'மொத்த லாபம்', 'reports.financial']],
    ],
    'quotations' => ['name' => ['Quotations', 'விலைப்புள்ளிகள்'], 'about' => ['Send a price before the sale.', 'விற்பனைக்கு முன் விலை அனுப்ப.'], 'group' => 'selling', 'standard' => true, 'needs' => ['products', 'customers'], 'permissions' => $crud, 'menu' => ['quotations' => ['Quotations', 'விலைப்புள்ளிகள்', 'sell', 'file-text', 'quotations.view']]],
    'sales_orders' => ['name' => ['Sales Orders', 'விற்பனை ஆர்டர்கள்'], 'about' => ['Orders taken now and delivered later.', 'இப்போது பெற்று, பின்னர் வழங்கும் ஆர்டர்கள்.'], 'group' => 'selling', 'standard' => true, 'needs' => ['products', 'customers'], 'permissions' => [...$crud, 'approve'], 'menu' => ['sales_orders' => ['Sales orders', 'விற்பனை ஆர்டர்கள்', 'sell', 'clipboard', 'sales_orders.view']]],
    'accounts' => ['name' => ['Accounts', 'கணக்குகள்'], 'about' => ['Expenses, cash and bank books.', 'செலவுகள், ரொக்கம் மற்றும் வங்கிக் கணக்கு.'], 'group' => 'accounts', 'standard' => true, 'needs' => ['payments'], 'permissions' => $crud, 'menu' => ['accounts' => ['Accounts', 'கணக்குகள்', 'manage', 'wallet', 'accounts.view']]],
    'gst_reports' => ['name' => ['GST Reports', 'GST அறிக்கைகள்'], 'about' => ['Figures for GST returns. Needs a GSTIN.', 'GST தாக்கலுக்கான விவரங்கள். GSTIN தேவை.'], 'group' => 'compliance', 'standard' => true, 'gstin' => true, 'needs' => ['reports', 'sales'], 'permissions' => ['view'], 'menu' => ['gst_reports' => ['GST reports', 'GST அறிக்கைகள்', 'manage', 'chart', 'gst_reports.view']]],

    // ---- Always on ----
    'users' => [
        'name' => ['Users & Roles', 'பயனர்கள் & பொறுப்புகள்'], 'about' => ['Staff sign-ins and what each may do.', 'பணியாளர் உள்நுழைவு மற்றும் அனுமதிகள்.'], 'group' => 'core', 'core' => true, 'built' => true, 'permissions' => $crud,
        'special' => ['see_activity' => ['See activity and sign-in history', 'செயல்பாடு மற்றும் உள்நுழைவு வரலாற்றைப் பார்க்க']],
        'menu' => ['settings.users' => ['Users & roles', 'பயனர்கள் & பொறுப்புகள்', 'settings', 'user-cog', 'users.view'], 'settings.activity' => ['Activity', 'செயல்பாடு', 'settings', 'history', 'users.see_activity']],
    ],
    'settings' => [
        'name' => ['Settings', 'அமைப்புகள்'], 'about' => ['How the app works for your business.', 'உங்கள் வணிகத்திற்கான அமைப்புகள்.'], 'group' => 'core', 'core' => true, 'built' => true, 'permissions' => ['view', 'edit'],
        'menu' => ['settings.business' => ['Business', 'வணிகம்', 'settings', 'store', 'settings.view'], 'settings.modules' => ['Modules', 'தொகுதிகள்', 'settings', 'layers', 'settings.view'], 'settings.fields' => ['Fields', 'புலங்கள்', 'settings', 'list', 'settings.view'], 'settings.invoice' => ['Invoice', 'இன்வாய்ஸ்', 'settings', 'file-text', 'settings.view']],
    ],

    // ---- Optional ----
    'barcode' => [
        'name' => ['Barcode', 'பார்கோடு'], 'about' => ['Scan products and print labels.', 'பொருட்களை ஸ்கேன் செய்து லேபிள் அச்சிட.'], 'group' => 'products', 'needs' => ['products'], 'capabilities' => ['barcode'],
        'fields' => [['product', 'barcode', 'Barcode', 'பார்கோடு', 'text', $col + ['is_searchable' => true, 'sort_order' => 25]]],
        'columns' => ['barcode' => ['Barcode', 'பார்கோடு']],
    ],
    'batch_expiry' => [
        'name' => ['Batch & Expiry', 'பேட்ச் & காலாவதி'], 'about' => ['Track batches and sell the oldest first.', 'பேட்ச் வாரியாகக் கண்காணிக்க; பழையதை முதலில் விற்க.'], 'group' => 'stock', 'needs' => ['stock'], 'capabilities' => ['batch_expiry'],
        'fields' => [['product', 'track_batches', 'Track batches and expiry', 'பேட்ச் மற்றும் காலாவதியைக் கண்காணி', 'boolean', ['sort_order' => 200]], ['product', 'expiry_alert_days', 'Warn before expiry', 'காலாவதிக்கு முன் எச்சரிக்கை', 'number', ['unit' => 'days', 'rules' => ['min' => 0, 'max' => 3650], 'sort_order' => 201]]],
        'columns' => ['batch' => ['Batch', 'பேட்ச்'], 'expiry' => ['Expiry', 'காலாவதி']], 'widgets' => ['expiring_soon' => ['Expiring soon', 'விரைவில் காலாவதியாகும்', 'stock.view']],
    ],
    'serial_numbers' => [
        'name' => ['Serial Numbers', 'வரிசை எண்கள்'], 'about' => ['Know which unit went to which customer.', 'எந்த அலகு யாருக்கு விற்கப்பட்டது என்பதை அறிய.'], 'group' => 'stock', 'needs' => ['stock'], 'capabilities' => ['serial_tracking'],
        'fields' => [['product', 'track_serials', 'Track serial numbers', 'வரிசை எண்களைக் கண்காணி', 'boolean', ['sort_order' => 210]]],
        'columns' => ['serial_number' => ['Serial Number', 'வரிசை எண்']],
    ],
    'warranty' => [
        'name' => ['Warranty', 'உத்தரவாதம்'], 'about' => ['Warranty periods and claims.', 'உத்தரவாதக் காலம் மற்றும் கோரிக்கைகள்.'], 'group' => 'products', 'needs' => ['products'], 'capabilities' => ['warranty'], 'permissions' => ['view', 'create', 'edit'],
        'menu' => ['warranty' => ['Warranty', 'உத்தரவாதம்', 'service', 'shield', 'warranty.view']],
        'fields' => [['product', 'warranty_months', 'Warranty', 'உத்தரவாதம்', 'number', ['unit' => 'months', 'rules' => ['min' => 0, 'max' => 600], 'sort_order' => 220]]],
        'columns' => ['warranty' => ['Warranty', 'உத்தரவாதம்']],
    ],
    'variants' => [
        'name' => ['Variants', 'வகைகள்'], 'about' => ['One product in several sizes or colours.', 'ஒரே பொருள் பல அளவு அல்லது நிறங்களில்.'], 'group' => 'products', 'needs' => ['products'], 'capabilities' => ['variants'],
        'fields' => [['product', 'size', 'Size', 'அளவு', 'text', ['is_searchable' => true, 'sort_order' => 150]], ['product', 'colour', 'Colour', 'நிறம்', 'text', ['is_searchable' => true, 'sort_order' => 151]]],
        'columns' => ['size' => ['Size', 'அளவு'], 'colour' => ['Colour', 'நிறம்']],
    ],
    'flavours' => [
        'name' => ['Flavours & Servings', 'சுவைகள் & பரிமாறல்'], 'about' => ['Flavours, sizes, cups, cones and family packs.', 'சுவை, அளவு, கப், கோன் மற்றும் குடும்பப் பேக்.'], 'group' => 'products', 'needs' => ['products'], 'built' => true, 'capabilities' => ['variants'],
        'fields' => [
            ['product', 'flavour', 'Flavour', 'சுவை', 'text', ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 160]],
            ['product', 'serving_size', 'Serving size', 'பரிமாறும் அளவு', 'select', $options(['small' => ['Small', 'சிறியது'], 'medium' => ['Medium', 'நடுத்தரம்'], 'large' => ['Large', 'பெரியது']]) + ['sort_order' => 161]],
            ['product', 'serving_type', 'Served as', 'பரிமாறும் விதம்', 'select', $options(['cup' => ['Cup', 'கப்'], 'cone' => ['Cone', 'கோன்'], 'stick' => ['Stick', 'குச்சி'], 'family_pack' => ['Family pack', 'குடும்பப் பேக்']]) + ['sort_order' => 162]],
        ],
        'columns' => ['flavour' => ['Flavour', 'சுவை'], 'serving_size' => ['Size', 'அளவு']], 'widgets' => ['top_flavours' => ['Top flavours', 'அதிகம் விற்ற சுவைகள்', 'sales.view']],
    ],
    'pack_units' => [
        'name' => ['Pack & Piece Units', 'பேக் & தனி அலகு'], 'about' => ['Buy in boxes, sell in pieces.', 'பெட்டியாக வாங்கி, தனியாக விற்க.'], 'group' => 'products', 'needs' => ['products'], 'capabilities' => ['pack_units'],
        'fields' => [['product', 'pack_unit', 'Pack unit', 'பேக் அலகு', 'text', ['sort_order' => 61]], ['product', 'pieces_per_pack', 'Pieces per pack', 'ஒரு பேக்கில் எண்ணிக்கை', 'number', ['rules' => ['min' => 1], 'sort_order' => 62]]],
        'columns' => ['pack' => ['Pack', 'பேக்']],
    ],
    'price_tiers' => [
        'name' => ['Wholesale & Retail Pricing', 'மொத்த & சில்லறை விலை'], 'about' => ['A second price for bulk buyers.', 'மொத்தமாக வாங்குவோருக்குத் தனி விலை.'], 'group' => 'products', 'needs' => ['products', 'customers'], 'capabilities' => ['price_tiers'],
        'fields' => [
            ['product', 'wholesale_price', 'Wholesale price', 'மொத்த விலை', 'decimal', ['unit' => '₹', 'rules' => ['min' => 0], 'sort_order' => 101]],
            ['product', 'wholesale_min_qty', 'Wholesale from quantity', 'மொத்த விலைக்கான குறைந்த அளவு', 'decimal', ['rules' => ['min' => 0], 'sort_order' => 102]],
            ['customer', 'price_tier', 'Price list', 'விலைப் பட்டியல்', 'select', $options(['retail' => ['Retail', 'சில்லறை'], 'wholesale' => ['Wholesale', 'மொத்தம்']]) + ['sort_order' => 60]],
        ],
    ],
    'weighed_sale' => [
        'name' => ['Sale by Weight', 'எடை மூலம் விற்பனை'], 'about' => ['Sell loose goods by kilo or gram.', 'கிலோ அல்லது கிராமில் விற்க.'], 'group' => 'products', 'needs' => ['products'], 'capabilities' => ['weighed_sale'],
        'fields' => [['product', 'sold_by_weight', 'Sold by weight', 'எடை மூலம் விற்பனை', 'boolean', ['sort_order' => 63]], ['product', 'net_weight', 'Net weight', 'நிகர எடை', 'decimal', ['unit' => 'g', 'rules' => ['min' => 0], 'sort_order' => 64]]],
    ],
    'counter_pos' => [
        'name' => ['Counter Billing (POS)', 'கவுண்டர் பில்லிங் (POS)'], 'about' => ['A fast billing screen for the counter.', 'கவுண்டருக்கான விரைவு பில்லிங்.'], 'group' => 'selling', 'capabilities' => ['pos_counter'], 'needs' => ['sales'], 'permissions' => ['view', 'create'],
        'menu' => ['counter_pos' => ['Counter billing', 'கவுண்டர் பில்லிங்', 'sell', 'zap', 'counter_pos.create']],
    ],
    'thermal_receipts' => ['name' => ['Thermal Receipts', 'தெர்மல் ரசீது'], 'about' => ['Print 58 mm and 80 mm receipts.', '58 மிமீ மற்றும் 80 மிமீ ரசீது அச்சிட.'], 'group' => 'selling', 'needs' => ['sales'], 'capabilities' => ['thermal_print']],
    'combos' => ['name' => ['Combo Offers', 'காம்போ சலுகைகள்'], 'about' => ['Sell several products at one price.', 'பல பொருட்களை ஒரே விலையில் விற்க.'], 'group' => 'selling', 'needs' => ['sales'], 'capabilities' => ['combos'], 'permissions' => $crud, 'menu' => ['combos' => ['Combos', 'காம்போக்கள்', 'stock', 'gift', 'combos.view']]],
    'addons' => ['name' => ['Toppings & Add-ons', 'டாப்பிங் & கூடுதல்கள்'], 'about' => ['Extras added to an item on the bill.', 'பில்லில் சேர்க்கும் கூடுதல்கள்.'], 'group' => 'selling', 'needs' => ['sales'], 'capabilities' => ['addons'], 'permissions' => $crud, 'menu' => ['addons' => ['Toppings', 'டாப்பிங்ஸ்', 'stock', 'sparkles', 'addons.view']], 'columns' => ['addons' => ['Add-ons', 'கூடுதல்கள்']]],
    'wastage' => ['name' => ['Wastage', 'வீணானவை'], 'about' => ['Record melted, broken or spoiled stock.', 'உருகிய, உடைந்த அல்லது கெட்டுப்போன இருப்பு.'], 'group' => 'stock', 'capabilities' => ['wastage'], 'needs' => ['stock'], 'permissions' => ['view', 'create', 'approve'], 'menu' => ['wastage' => ['Wastage', 'வீணானவை', 'stock', 'trash', 'wastage.view']], 'widgets' => ['wastage_month' => ['Wastage this month', 'இந்த மாத வீணானவை', 'wastage.view']]],
    'ingredients' => ['name' => ['Ingredients', 'மூலப்பொருட்கள்'], 'about' => ['What each product is made from.', 'ஒவ்வொரு பொருளின் மூலப்பொருட்கள்.'], 'group' => 'stock', 'capabilities' => ['ingredients'], 'needs' => ['stock'], 'permissions' => $crud, 'menu' => ['ingredients' => ['Ingredients', 'மூலப்பொருட்கள்', 'stock', 'flask', 'ingredients.view']]],
    'vehicle_fit' => [
        'name' => ['Vehicle Compatibility', 'வாகனப் பொருத்தம்'], 'about' => ['Find the parts that fit a vehicle.', 'வாகனத்திற்குப் பொருந்தும் பாகங்களைக் கண்டறிய.'], 'group' => 'products', 'needs' => ['products'], 'built' => true, 'capabilities' => ['vehicle_fit'],
        'fields' => [['product', 'vehicle_make', 'Vehicle manufacturer', 'வாகன உற்பத்தியாளர்', 'text', ['is_searchable' => true, 'sort_order' => 170]], ['product', 'vehicle_model', 'Compatible vehicle', 'பொருந்தும் வாகனம்', 'text', ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 171]], ['product', 'vehicle_years', 'Model years', 'மாடல் ஆண்டுகள்', 'text', ['sort_order' => 172]]],
        'columns' => ['compatible_vehicle' => ['Compatible Vehicle', 'பொருந்தும் வாகனம்']],
    ],
    'part_numbers' => [
        'name' => ['Part Numbers', 'பாக எண்கள்'], 'about' => ['OEM and aftermarket part numbers.', 'OEM மற்றும் பிற தயாரிப்பு பாக எண்கள்.'], 'group' => 'products', 'needs' => ['products'], 'built' => true, 'capabilities' => ['part_numbers'],
        'fields' => [['product', 'part_number', 'Part number', 'பாக எண்', 'text', ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 15]], ['product', 'part_origin', 'Part type', 'பாக வகை', 'select', $options(['oem' => ['OEM', 'OEM'], 'aftermarket' => ['Aftermarket', 'பிற தயாரிப்பு']]) + ['sort_order' => 16]]],
        'columns' => ['part_number' => ['Part Number', 'பாக எண்']],
    ],
    'tech_specs' => [
        'name' => ['Technical Specifications', 'தொழில்நுட்ப விவரங்கள்'], 'about' => ['Model, capacity and wattage.', 'மாடல், திறன் மற்றும் வாட்டேஜ்.'], 'group' => 'products', 'needs' => ['products'], 'built' => true, 'capabilities' => ['tech_specs'],
        'fields' => [['product', 'manufacturer', 'Manufacturer', 'உற்பத்தியாளர்', 'text', ['is_searchable' => true, 'sort_order' => 180]], ['product', 'model_number', 'Model number', 'மாடல் எண்', 'text', ['is_searchable' => true, 'show_in_list' => true, 'sort_order' => 181]], ['product', 'capacity', 'Capacity', 'திறன்', 'text', ['show_in_list' => true, 'sort_order' => 182]], ['product', 'wattage', 'Wattage', 'வாட்டேஜ்', 'decimal', ['unit' => 'W', 'rules' => ['min' => 0], 'sort_order' => 183]]],
        'columns' => ['model' => ['Model', 'மாடல்'], 'capacity' => ['Capacity', 'திறன்']],
    ],
    'installation' => ['name' => ['Installation Management', 'நிறுவல் மேலாண்மை'], 'about' => ['Installation jobs, dates and charges.', 'நிறுவல் பணிகள், தேதிகள் மற்றும் கட்டணம்.'], 'group' => 'service', 'needs' => ['products', 'customers', 'sales_orders'], 'capabilities' => ['installation'], 'permissions' => $crud, 'menu' => ['installation' => ['Installations', 'நிறுவல்கள்', 'service', 'wrench', 'installation.view']], 'widgets' => ['pending_installations' => ['Pending installations', 'நிலுவை நிறுவல்கள்', 'installation.view']]],
    'site_survey' => ['name' => ['Site Survey', 'தள ஆய்வு'], 'about' => ['Visit the site and note its details before quoting.', 'விலை கொடுப்பதற்கு முன் இடத்தைப் பார்வையிட்டுக் குறித்துக்கொள்ள.'], 'group' => 'service', 'needs' => ['customers'], 'permissions' => $crud, 'menu' => ['site_survey' => ['Site surveys', 'தள ஆய்வுகள்', 'service', 'clipboard', 'site_survey.view']]],
    'solar_system_builder' => ['name' => ['Solar System Builder', 'சோலார் அமைப்பு வடிவமைப்பு'], 'about' => ['Put panels, inverter and structure together into one system.', 'பேனல், இன்வெர்ட்டர் மற்றும் கட்டமைப்பை ஒரே அமைப்பாகச் சேர்க்க.'], 'group' => 'selling', 'needs' => ['products', 'tech_specs', 'quotations'], 'permissions' => $crud, 'menu' => ['solar_system_builder' => ['System builder', 'அமைப்பு வடிவமைப்பு', 'sell', 'sun', 'solar_system_builder.view']]],
    'service_management' => ['name' => ['Service Management', 'சேவை மேலாண்மை'], 'about' => ['Complaints and service visits.', 'புகார்கள் மற்றும் சேவை வருகைகள்.'], 'group' => 'service', 'needs' => ['customers'], 'permissions' => $crud, 'menu' => ['service_management' => ['Service', 'சேவை', 'service', 'wrench', 'service_management.view']]],
    'amc' => ['name' => ['AMC', 'ஆண்டு பராமரிப்பு (AMC)'], 'about' => ['Yearly maintenance contracts and their visits.', 'ஆண்டு பராமரிப்பு ஒப்பந்தங்கள் மற்றும் வருகைகள்.'], 'group' => 'service', 'needs' => ['service_management'], 'permissions' => $crud, 'menu' => ['amc' => ['AMC', 'AMC', 'service', 'shield', 'amc.view']]],
    'service_repairs' => ['name' => ['Service & Repairs', 'சேவை & பழுதுபார்ப்பு'], 'about' => ['Items taken in for repair, until they go back.', 'பழுதுக்குப் பெற்ற பொருட்கள், திருப்பித் தரும் வரை.'], 'group' => 'service', 'needs' => ['products', 'customers'], 'permissions' => $crud, 'menu' => ['service_repairs' => ['Repairs', 'பழுதுபார்ப்பு', 'service', 'wrench', 'service_repairs.view']]],
    'imei_tracking' => ['name' => ['IMEI Tracking', 'IMEI கண்காணிப்பு'], 'about' => ['The IMEI of every phone bought and sold.', 'வாங்கிய மற்றும் விற்ற ஒவ்வொரு கைபேசியின் IMEI.'], 'group' => 'stock', 'needs' => ['serial_numbers']],
    'project_quotes' => ['name' => ['Project Quotations', 'திட்ட விலைப்புள்ளிகள்'], 'about' => ['Quote a whole project and bill it in stages.', 'முழு திட்டத்திற்கும் விலை கொடுத்து, கட்டங்களாக பில் செய்ய.'], 'group' => 'selling', 'capabilities' => ['project_quotes'], 'needs' => ['sales'], 'permissions' => [...$crud, 'approve'], 'menu' => ['project_quotes' => ['Project quotations', 'திட்ட விலைப்புள்ளிகள்', 'sell', 'clipboard', 'project_quotes.view']], 'widgets' => ['open_quotes' => ['Open quotations', 'திறந்த விலைப்புள்ளிகள்', 'project_quotes.view']]],
    'customer_credit' => ['name' => ['Customer Credit', 'வாடிக்கையாளர் கடன்'], 'about' => ['Credit limits, dues and reminders.', 'கடன் வரம்பு, நிலுவை மற்றும் நினைவூட்டல்.'], 'group' => 'selling', 'capabilities' => ['customer_credit'], 'needs' => ['customers', 'payments'], 'fields' => [['customer', 'credit_limit', 'Credit limit', 'கடன் வரம்பு', 'decimal', $col + ['unit' => '₹', 'rules' => ['min' => 0], 'sort_order' => 70]]]],
    'stock_transfer' => ['name' => ['Locations & Stock Transfer', 'இடங்கள் & இருப்பு மாற்றம்'], 'about' => ['Several shops or godowns, and transfers between them.', 'பல கடைகள் அல்லது கிடங்குகளுக்கு இடையே மாற்றம்.'], 'group' => 'stock', 'capabilities' => ['stock_transfer'], 'needs' => ['stock'], 'permissions' => ['view', 'create', 'approve'], 'menu' => ['stock_transfer' => ['Stock transfer', 'இருப்பு மாற்றம்', 'stock', 'arrows', 'stock_transfer.view']]],
    'medicine' => [
        'name' => ['Medicine Details', 'மருந்து விவரங்கள்'], 'about' => ['Composition, schedule and prescription needs.', 'மருந்துக் கலவை, அட்டவணை மற்றும் மருந்துச்சீட்டு.'], 'group' => 'products', 'capabilities' => ['medicine'], 'needs' => ['batch_expiry'],
        'fields' => [['product', 'composition', 'Composition', 'மருந்துக் கலவை', 'text', ['is_searchable' => true, 'sort_order' => 190]], ['product', 'drug_schedule', 'Schedule', 'அட்டவணை', 'select', $options(['none' => ['None', 'இல்லை'], 'h' => ['Schedule H', 'அட்டவணை H'], 'h1' => ['Schedule H1', 'அட்டவணை H1'], 'x' => ['Schedule X', 'அட்டவணை X']]) + ['sort_order' => 191]], ['product', 'needs_prescription', 'Needs a prescription', 'மருந்துச்சீட்டு தேவை', 'boolean', ['sort_order' => 192]]],
    ],
    'eway_bill' => ['name' => ['E-Way Bill', 'இ-வே பில்'], 'about' => ['E-Way Bills through an authorised provider. Needs a GSTIN.', 'அங்கீகரிக்கப்பட்ட வழங்குநர் மூலம் இ-வே பில். GSTIN தேவை.'], 'group' => 'compliance', 'gstin' => true, 'capabilities' => ['eway_bill'], 'needs' => ['sales'], 'permissions' => ['view', 'create', 'edit'], 'special' => ['cancel' => ['Cancel E-Way Bills', 'இ-வே பில்லை ரத்து செய்ய']], 'menu' => ['eway_bill' => ['E-Way Bills', 'இ-வே பில்கள்', 'manage', 'route', 'eway_bill.view']]],
    // Reserved: switched on for everyone once a provider is connected (Phase 4).
    'e_invoice' => ['name' => ['E-Invoice', 'இ-இன்வாய்ஸ்'], 'about' => ['E-invoices (IRN) through an authorised provider.', 'அங்கீகரிக்கப்பட்ட வழங்குநர் மூலம் இ-இன்வாய்ஸ் (IRN).'], 'group' => 'compliance', 'gstin' => true, 'capabilities' => ['e_invoice'], 'needs' => ['sales'], 'active' => false],
];
