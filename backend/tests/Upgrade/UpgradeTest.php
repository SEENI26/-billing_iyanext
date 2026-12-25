<?php

use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/* A database as it was before memberships, subscriptions and module assignment, with one business in it. It has its own schema, removed at the end. */

beforeEach(function () {
    $default = config('database.default');
    $this->name = config("database.connections.$default.database").'_upgrade';
    DB::statement("drop database if exists `$this->name`");
    DB::statement("create database `$this->name`");
    config(['database.connections.upgrade' => ['database' => $this->name] + config("database.connections.$default")]);
    $this->migrate = fn (string $until) => Artisan::call('migrate', ['--database' => 'upgrade', '--realpath' => true, '--force' => true,
        '--path' => array_values(array_filter(glob(database_path('migrations/*.php')), fn ($file) => basename($file) < $until))]);
    $this->db = fn (string $table) => DB::connection('upgrade')->table($table);
});

afterEach(function () {
    DB::purge('upgrade');
    DB::statement("drop database if exists `$this->name`");
});

it('keeps everything an existing business has, through every migration and the seeder', function () {
    ($this->migrate)('2026_12_27');
    $add = fn (string $table, array $row) => ($this->db)($table)->insertGetId($row);
    $time = ['created_at' => '2026-12-20 20:00:00', 'updated_at' => '2026-12-20 20:00:00'];

    $state = $add('states', ['gst_code' => '33', 'name' => 'Tamil Nadu', 'name_ta' => 'தமிழ்நாடு']);
    $plan = $add('plans', ['key' => 'standard', 'name' => 'Standard', 'trial_days' => 14, 'user_limit' => 5, 'is_default' => true]);
    $small = $add('plans', ['key' => 'small', 'name' => 'Small', 'includes_all_modules' => false]);
    $industry = $add('industries', ['key' => 'solar', 'name' => 'Solar & Electrical Dealer', 'name_ta' => 'சோலார்']);
    $renamed = $add('industries', ['key' => 'custom', 'name' => 'Our own name', 'name_ta' => 'எங்கள் பெயர்']);
    $module = fn (string $key, string $name, bool $core) => $add('modules', ['key' => $key, 'name' => $name, 'name_ta' => $name, 'group' => $core ? 'core' : 'service', 'is_core' => $core]);
    $modules = [];
    foreach (['products', 'stock', 'customers', 'suppliers', 'purchases', 'sales', 'payments', 'reports', 'users', 'settings'] as $key) {
        $modules[$key] = $module($key, ucfirst($key), true);
    }
    $modules['installation'] = $module('installation', 'Installation & Service', false);
    $modules['barcode'] = $module('barcode', 'Barcode', false);
    ($this->db)('platform_settings')->insert(['key' => 'catalogue_version', 'value' => '7']);
    $brand = $add('field_definitions', ['module_id' => $modules['products'], 'entity' => 'product', 'key' => 'brand', 'label' => 'Make', 'label_ta' => 'பிராண்ட்', 'type' => 'text']);
    ($this->db)('industry_modules')->insert([['industry_id' => $industry, 'module_id' => $modules['installation'], 'on_by_default' => true], ['industry_id' => $industry, 'module_id' => $modules['barcode'], 'on_by_default' => false]]);
    ($this->db)('plan_modules')->insert(['plan_id' => $small, 'module_id' => $modules['installation']]);

    $business = fn (string $code, array $more) => $add('tenants', $more + $time + ['public_code' => $code, 'business_name' => $code, 'owner_name' => 'Kavitha', 'mobile' => '9876543210', 'email' => "$code@shop.test", 'address' => '1 Main Road', 'state_id' => $state, 'district' => 'Madurai', 'pin_code' => '625001', 'industry_id' => $industry, 'plan_id' => $plan, 'gst_status' => 'unregistered']);
    $trying = $business('TRYING', ['status' => 'trial', 'trial_ends_at' => '2027-01-03 20:00:00']);
    $shut = $business('SHUT', ['status' => 'suspended', 'suspended_at' => '2026-12-21 00:00:00', 'suspension_reason' => 'Dues']);
    $left = $business('LEFT', ['status' => 'cancelled', 'plan_id' => $small]);

    $in = ['tenant_id' => $trying];
    $user = $add('users', $in + $time + ['name' => 'Kavitha', 'email' => 'k@shop.test', 'password' => 'hash', 'is_active' => true, 'last_login_at' => '2026-12-24 10:00:00']);
    $gone = $add('users', $in + $time + ['name' => 'Ravi', 'mobile' => '9123456780', 'password' => 'hash', 'is_active' => false]);
    $role = $add('roles', $in + ['key' => 'owner', 'name' => 'Owner', 'is_owner' => true, 'permissions' => '[]']);
    $add('user_roles', $in + ['user_id' => $user, 'role_id' => $role]);
    $add('tenant_modules', $in + $time + ['module_id' => $modules['installation'], 'enabled' => true, 'set_by' => 'industry']);
    $add('tenant_modules', $in + $time + ['module_id' => $modules['barcode'], 'enabled' => false, 'set_by' => 'owner']);
    $location = $add('locations', $in + ['name' => 'Shop', 'is_default' => true]);
    $unit = $add('units', $in + ['name' => 'Nos']);
    $product = $add('products', $in + ['name' => 'Panel', 'unit_id' => $unit, 'selling_price' => '100', 'attributes' => '{}']);
    $add('stock_movements', $in + ['location_id' => $location, 'product_id' => $product, 'kind' => 'opening', 'quantity' => '4', 'unit_cost' => '90', 'balance_after' => '4', 'average_after' => '90', 'source_type' => 'test', 'source_id' => 1, 'user_id' => $user, 'happened_on' => '2026-12-20']);

    ($this->migrate)('9999');
    $check = function () use ($trying, $shut, $left, $user, $gone, $plan, $small, $brand, $industry, $renamed) {
        $of = fn (string $table, int $tenant) => ($this->db)($table)->where('tenant_id', $tenant);
        // People and their history.
        expect($of('tenant_user_memberships', $trying)->pluck('status', 'user_id')->all())->toBe([$user => 'active', $gone => 'inactive'])
            ->and($of('tenant_user_memberships', $trying)->where('user_id', $user)->value('last_login_at'))->toBe('2026-12-24 10:00:00')
            ->and($of('user_roles', $trying)->value('user_id'))->toBe($user)->and($of('stock_movements', $trying)->value('user_id'))->toBe($user);
        // Status, dates (in India: a day later than in UTC) and limits.
        expect(($this->db)('tenants')->pluck('status', 'id')->all())->toBe([$trying => 'active', $shut => 'suspended', $left => 'archived']);
        expect((array) $of('subscriptions', $trying)->first(['plan_id', 'starts_on', 'trial_ends_on', 'ends_on', 'is_current']))->toBe(['plan_id' => $plan, 'starts_on' => '2026-12-21', 'trial_ends_on' => '2027-01-04', 'ends_on' => null, 'is_current' => 1])
            ->and($of('subscription_limits', $trying)->where('key', 'users')->value('value'))->toBe(5)->and($of('subscriptions', $left)->value('plan_id'))->toBe($small);
        // Modules: all that was always on is given, and what was off stays off.
        $ids = ($this->db)('modules')->pluck('id', 'key');
        $on = $of('tenant_modules', $trying)->pluck('enabled', 'module_id');
        foreach (['products', 'categories', 'stock', 'customers', 'suppliers', 'purchases', 'sales', 'payments', 'reports', 'installation', 'sales_orders'] as $key) {
            expect($on->get($ids[$key]))->toBe(1, $key);
        }
        expect($on[$ids['barcode']])->toBe(0)->and($on->has($ids['users']))->toBeFalse();
        expect(($this->db)('plan_modules')->where('plan_id', $small)->pluck('module_id'))->toContain($ids['products'], $ids['sales_orders'], $ids['installation']);
        expect(($this->db)('modules')->where('is_core', true)->whereNotIn('key', ['dashboard'])->pluck('key')->sort()->values()->all())->toBe(['settings', 'users']);
        expect((array) ($this->db)('field_definitions')->where('id', $brand)->first(['module_id', 'label']))->toBe(['module_id' => $ids['categories'], 'label' => 'Make']);
        expect(($this->db)('industries')->whereIn('id', [$industry, $renamed])->pluck('name')->all())->toBe(['Solar Retail', 'Our own name'])
            ->and(($this->db)('modules')->where('key', 'installation')->value('name'))->toBe('Installation Management');
    };
    $check();
    expect((int) json_decode(($this->db)('platform_settings')->where('key', 'catalogue_version')->value('value')))->toBeGreaterThan(7);

    // Twice, as on every deploy.
    $seed = fn () => DB::usingConnection('upgrade', fn () => app(CatalogueSeeder::class)->run());
    $seed();
    $counts = fn () => array_map(fn ($t) => ($this->db)($t)->count(), ['modules', 'industries', 'industry_modules', 'module_dependencies', 'field_definitions', 'module_widgets', 'tenant_modules']);
    $before = $counts();
    $seed();
    $check();
    expect($counts())->toBe($before);
    expect(($this->db)('modules')->where('key', 'products')->value('is_built'))->toBe(1);
    expect(($this->db)('industries')->where('key', 'solar_dealer')->exists())->toBeTrue();
    // A new module reaches an existing industry, and no existing business.
    $amc = ($this->db)('modules')->where('key', 'amc')->value('id');
    expect(($this->db)('industry_modules')->where(['industry_id' => $industry, 'module_id' => $amc])->exists())->toBeTrue()
        ->and(($this->db)('tenant_modules')->where('module_id', $amc)->exists())->toBeFalse();
});
