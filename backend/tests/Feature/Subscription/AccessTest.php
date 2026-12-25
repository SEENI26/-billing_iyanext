<?php

use App\Modules\Import\ImportRun;
use App\Modules\Import\ImportService;
use App\Modules\Import\ProcessImport;
use App\Modules\Platform\BusinessQuery;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\TenantStatus;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->tenant = makeTenant();
    $this->user = makeUser($this->tenant);
    $this->state = fn () => app(BusinessAccess::class)->state($this->tenant->refresh());
    $this->ask = function () {
        Auth::forgetGuards();
        $this->actingAs($this->user);

        return $this->getJson('/api/v1/auth/me');
    };
});

it('answers a direct API call with the reason a business is shut', function (array $tenant, array $subscription, string $state, string $code) {
    $this->tenant->update($tenant);
    subscribe($this->tenant, $subscription);
    expect(($this->state)())->toBe($state);
    ($this->ask)()->assertForbidden()->assertJsonPath('code', $code);
    foreach (BusinessAccess::STATES as $other) {
        expect(BusinessQuery::inState(BusinessQuery::base(), $other)->count())->toBe($other === $state ? 1 : 0, $other);
    }
})->with([
    'draft' => [['status' => TenantStatus::Draft], [], 'draft', 'business_not_active'],
    'pending' => [['status' => TenantStatus::Pending], [], 'pending', 'business_not_active'],
    'suspended' => [['status' => TenantStatus::Suspended], [], 'suspended', 'tenant_suspended'],
    'archived' => [['status' => TenantStatus::Archived], [], 'archived', 'business_archived'],
    'starts later' => [[], ['starts_on' => '2099-01-01'], 'not_started', 'subscription_not_started'],
    'no dates' => [[], ['starts_on' => null], 'not_started', 'subscription_not_started'],
    'trial over' => [[], ['starts_on' => '2024-01-01', 'trial_days' => 14], 'trial_ended', 'trial_ended'],
    'expired' => [[], ['starts_on' => '2024-01-01', 'ends_on' => '2024-12-31'], 'expired', 'subscription_expired'],
]);

it('is open on trial and while the subscription runs', function (array $subscription, string $state) {
    subscribe($this->tenant, $subscription);
    expect(($this->state)())->toBe($state);
    ($this->ask)()->assertOk();
    expect(BusinessQuery::inState(BusinessQuery::base(), $state)->count())->toBe(1);
})->with([
    'no end' => [['starts_on' => '2024-01-01'], 'active'],
    'on trial' => [fn () => ['starts_on' => now('Asia/Kolkata')->toDateString(), 'trial_days' => 14], 'trial'],
    'paid after the trial' => [['starts_on' => '2024-01-01', 'trial_days' => 14, 'ends_on' => '2099-12-31'], 'active'],
]);

it('works until midnight in the shop on the last day, whatever the server\'s clock says', function () {
    subscribe($this->tenant, ['starts_on' => '2027-01-01', 'ends_on' => '2027-03-31']);
    $this->travelTo(new DateTime('2027-03-31 23:59:00', new DateTimeZone('Asia/Kolkata')));
    ($this->ask)()->assertOk();
    $this->travelTo(new DateTime('2027-04-01 00:00:00', new DateTimeZone('Asia/Kolkata')));
    ($this->ask)()->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    // Still the last day in Dubai, an hour and a half behind.
    $this->tenant->update(['timezone' => 'Asia/Dubai']);
    ($this->ask)()->assertOk();
    expect(BusinessQuery::endingWithin(BusinessQuery::base(), 0)->count())->toBe(1);
});

it('opens again when the subscription is renewed, and keeps the old one', function () {
    subscribe($this->tenant, ['starts_on' => '2024-01-01', 'ends_on' => '2024-12-31', 'limits' => ['products' => 5]]);
    $new = app(SubscriptionService::class)->renew($this->tenant, ['starts_on' => '2025-01-01', 'ends_on' => '2099-12-31']);
    ($this->ask)()->assertOk();
    expect($new->limits->firstWhere('key', 'products')->value)->toBe(5)->and(DB::table('subscriptions')->count())->toBe(2);
});

it('tells people whom to contact once support details are set', function () {
    app(PlatformSettings::class)->save(['support_phone' => '1800 000 000', 'support_email' => 'help@iyanext.test']);
    $this->tenant->update(['status' => TenantStatus::Suspended]);
    expect(($this->ask)()->json('message'))->toEndWith('1800 000 000, help@iyanext.test');
});

it('does not go on with queued work for a business that was shut meanwhile', function () {
    $this->seed(CatalogueSeeder::class);
    Storage::fake('local');
    Queue::fake();
    $owner = registerBusiness('grocery');
    $tenant = tenantOf($owner);
    asTenant($tenant, function () use ($tenant, $owner) {
        $run = app(ImportService::class)->start('customers', "Name\nMeena\n", 'a.csv', $owner);
        $tenant->update(['status' => TenantStatus::Suspended]);
        app()->call([new ProcessImport($run->id), 'handle']);
        expect(ImportRun::sole()->status)->toBe('failed');
    });
});
