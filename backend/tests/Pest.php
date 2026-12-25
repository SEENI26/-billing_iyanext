<?php

use App\Modules\Access\Models\Role;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\RegistrationService;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Unit', 'Feature', 'Isolation', 'Architecture', 'Performance');
pest()->extend(TestCase::class)->in('Concurrency', 'Upgrade');

function makeTenant(array $overrides = []): Tenant
{
    DB::table('states')->insertOrIgnore(['id' => 33, 'gst_code' => '33', 'name' => 'Tamil Nadu', 'name_ta' => 'தமிழ்நாடு']);
    DB::table('plans')->insertOrIgnore(['id' => 1, 'key' => 'standard', 'name' => 'Standard', 'is_default' => true]);
    DB::table('industries')->insertOrIgnore(['id' => 1, 'key' => 'test-industry', 'name' => 'Test', 'name_ta' => 'சோதனை']);

    $tenant = Tenant::create($overrides + [
        'business_name' => 'Test '.uniqid(), 'owner_name' => 'Owner', 'mobile' => '9876543210', 'email' => 'owner@example.test',
        'address' => '1 Main Road', 'state_id' => 33, 'district' => 'Madurai', 'pin_code' => '625001',
        'industry_id' => 1, 'gst_status' => 'unregistered', 'status' => 'active',
    ]);
    subscribe($tenant, ['plan_id' => 1, 'starts_on' => '2020-01-01']);

    return $tenant;
}

/** Changes the business's current subscription, or gives it its first. */
function subscribe(Tenant $tenant, array $data): Subscription
{
    return app(SubscriptionService::class)->set($tenant, $data);
}

function asTenant(Tenant $tenant, Closure $callback): mixed
{
    return app(TenantContext::class)->run($tenant, $callback);
}

function makeUser(Tenant $tenant, array $overrides = []): User
{
    return asTenant($tenant, fn () => User::create($overrides + [
        'name' => 'Person', 'email' => uniqid().'@example.test', 'mobile' => '9'.random_int(100000000, 999999999), 'password' => 'Secret123',
    ]));
}

/** Gives a business these modules as well, or takes them away. */
function changeModules(Tenant $tenant, array $add = [], array $remove = []): void
{
    asTenant($tenant->fresh(), function () use ($add, $remove) {
        $ids = TenantModule::where('enabled', true)->pluck('module_id');
        $has = Module::whereIn('id', $ids)->pluck('key')->all();
        app(TenantConfigurator::class)->assign(array_values(array_diff([...$has, ...$add], $remove)));
    });
}

/** The business a person works in, for people who work in one. */
function tenantOf(User $user): Tenant
{
    return app(IdentityLookup::class)->businessesOf($user)->sole();
}

/** The sign-up form, filled in, as it is sent. */
function registration(array $overrides = []): array
{
    return $overrides + [
        'business_name' => 'Sri Murugan Stores', 'owner_name' => 'Kavitha', 'mobile' => '98765 43210', 'email' => 'Kavitha@Shop.test',
        'address' => '12 West Masi Street',
        'state_id' => State::where('gst_code', '33')->value('id'), 'district' => 'Madurai', 'pin_code' => '625001', 'industry' => 'stationery',
        'gst_status' => 'registered', 'gstin' => '33AAPFU0939F1Z2', 'financial_year_start_month' => 4, 'language' => 'en',
    ];
}

/** Takes a business through sign-up, activation and the owner's invitation, and returns the owner. */
function registerBusiness(string $industry = 'stationery', array $overrides = []): User
{
    $tenant = app(RegistrationService::class)->request(registration($overrides + [
        'industry' => $industry, 'email' => uniqid().'@shop.test', 'mobile' => '9'.random_int(100000000, 999999999),
    ]));

    return acceptAsOwner($tenant, app(Lifecycle::class)->activate($tenant));
}

/** Opens the owner's link, as they would from the email, and chooses the password Secret123. */
function acceptAsOwner(Tenant $tenant, Invitation $invitation): User
{
    $invitations = app(InvitationService::class);

    return $invitations->accept(asTenant($tenant, fn () => $invitations->issue($invitation)), 'Secret123')[0];
}

/** A person in a business with one of its starting roles, or with exactly these permissions. */
function staffMember(User $owner, string|array $role): User
{
    $tenant = tenantOf($owner);
    $person = makeUser($tenant);
    asTenant($tenant, fn () => $person->roles()->attach(is_string($role)
        ? Role::where('key', $role)->value('id')
        : Role::create(['key' => uniqid(), 'name' => 'Test role', 'permissions' => $role])->id));

    return $person->fresh();
}
