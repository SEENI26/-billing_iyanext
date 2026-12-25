<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\RegistrationService;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(CatalogueSeeder::class));

it('registers a business and signs its owner in', function () {
    Notification::fake();
    $this->freezeTime();
    $this->postJson('/api/v1/register', registration())->assertCreated()->assertJsonPath('data.email', 'kavitha@shop.test')->assertJsonPath('data.mobile', '9876543210');

    $tenant = Tenant::sole();
    expect(app(BusinessAccess::class)->state($tenant))->toBe('trial')->and(app(SubscriptionService::class)->current($tenant)->trial_ends_on)->toBe(now('Asia/Kolkata')->addDays(14)->toDateString());
    $this->getJson('/api/v1/tenant/config')->assertOk()->assertJsonPath('data.business.name', 'Sri Murugan Stores')->assertJsonFragment(['screen' => 'settings.users']);
    asTenant($tenant, fn () => Notification::assertSentTo(User::sole(), VerifyEmail::class));
});

it('checks the GSTIN', function (array $change, bool $ok) {
    if (($change['state'] ?? null) !== null) {
        $change = ['state_id' => State::where('gst_code', $change['state'])->value('id')];
    }
    $response = $this->postJson('/api/v1/register', registration($change));
    $ok ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonValidationErrorFor('gstin');
})->with([
    'missing though registered' => [['gstin' => ''], false],
    'missing though composition' => [['gst_status' => 'composition', 'gstin' => null], false],
    'wrong check digit' => [['gstin' => '33AAPFU0939F1ZA'], false],
    'another state' => [['state' => '29'], false],
    'not needed when unregistered' => [['gst_status' => 'unregistered', 'gstin' => ''], true],
]);

it('refuses an email or mobile already in use, however it is typed', function () {
    $this->postJson('/api/v1/register', registration())->assertCreated();
    $this->postJson('/api/v1/register', registration(['mobile' => '9123456780', 'email' => 'KAVITHA@shop.test']))->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/register', registration(['email' => 'new@shop.test', 'mobile' => '+91 98765-43210']))->assertUnprocessable()->assertJsonValidationErrors('mobile');
    expect(Tenant::count())->toBe(1);
});

it('leaves nothing behind when two people register the same details at once', function (string $field, array $second) {
    $service = app(RegistrationService::class);
    $first = ['email' => 'kavitha@shop.test', 'mobile' => '9876543210'];
    $service->register(registration($first));

    // Both passed the form check, so the second reaches the database.
    expect(fn () => $service->register(registration($second + $first)))->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($field));
    expect(Tenant::count())->toBe(1);
})->with([['email', ['mobile' => '9123456780']], ['mobile', ['email' => 'other@shop.test']]]);

it('does not change an existing business when its industry is edited', function () {
    $tenant = tenantOf(registerBusiness('stationery'));
    $before = app(ConfigResolver::class)->for($tenant)->modules;
    Industry::where('key', 'stationery')->sole()->modules()->syncWithoutDetaching([Module::where('key', 'serial_numbers')->value('id') => ['on_by_default' => true]]);
    app(Catalogue::class)->touch();
    expect(app(ConfigResolver::class)->for($tenant)->modules)->toBe($before);
});

it('counts registering as the first sign-in', function () {
    $this->postJson('/api/v1/register', registration())->assertCreated();
    $this->getJson('/api/v1/login-history')->assertOk()->assertJsonPath('data.0.outcome', 'success');
    expect($this->getJson('/api/v1/staff')->json('data.0.last_login_at'))->not->toBeNull();
});
