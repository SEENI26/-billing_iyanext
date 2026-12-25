<?php

use App\Modules\Identity\Models\Invitation;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => $this->seed(CatalogueSeeder::class));

it('takes a request that waits, complete but shut, for the platform\'s staff', function () {
    $this->postJson('/api/v1/register', registration(['invoice_prefix' => 'SM/', 'invoice_start' => 51]))->assertStatus(202)->assertJsonMissingPath('data');
    $this->assertGuest('web');
    $tenant = Tenant::sole();
    expect($tenant->status->value)->toBe('pending')->and($tenant->created_via)->toBe('sign_up')->and($tenant->mobile)->toBe('9876543210')
        ->and(array_filter(app(Lifecycle::class)->checklist($tenant)))->toBe([])
        ->and(Mail::getSymfonyTransport()->messages())->toBeEmpty();
    asTenant($tenant, function () {
        expect(Invitation::sole())->state()->toBe('prepared')->email->toBe('kavitha@shop.test')
            ->and(TenantSetting::where('group', 'invoice')->sole()->value['series']['tax_invoice'])->toMatchArray(['prefix' => 'SM/', 'next_number' => 51]);
    });
});

it('checks the GSTIN', function (array $change, bool $ok) {
    if (($change['state'] ?? null) !== null) {
        $change = ['state_id' => State::where('gst_code', $change['state'])->value('id')];
    }
    $response = $this->postJson('/api/v1/register', registration($change));
    $ok ? $response->assertStatus(202) : $response->assertUnprocessable()->assertJsonValidationErrorFor('gstin');
})->with([
    'missing though registered' => [['gstin' => ''], false],
    'missing though composition' => [['gst_status' => 'composition', 'gstin' => null], false],
    'wrong check digit' => [['gstin' => '33AAPFU0939F1ZA'], false],
    'another state' => [['state' => '29'], false],
    'not needed when unregistered' => [['gst_status' => 'unregistered', 'gstin' => ''], true],
]);

it('takes one waiting request for an email, and does not tell who has a sign-in already', function () {
    registerBusiness('stationery', ['email' => 'kavitha@shop.test']);
    $this->postJson('/api/v1/register', registration())->assertStatus(202);
    $this->postJson('/api/v1/register', registration(['email' => 'KAVITHA@shop.test']))->assertUnprocessable()->assertJsonValidationErrors('email');
    expect(Tenant::count())->toBe(2);
});

it('gives a person who already has a business a second one with the same sign-in', function () {
    $owner = registerBusiness('stationery', ['email' => 'kavitha@shop.test']);
    $again = registerBusiness('grocery', ['email' => 'kavitha@shop.test']);
    expect($again->id)->toBe($owner->id);
    $this->actingAs($owner)->getJson('/api/v1/auth/businesses')->assertOk()->assertJsonCount(2, 'data');
});

it('can be closed', function () {
    $this->getJson('/api/v1/about')->assertOk()->assertExactJson(['data' => ['sign_up_open' => true, 'support_email' => null, 'support_phone' => null]]);
    app(PlatformSettings::class)->save(['sign_up_open' => false, 'support_phone' => '9876543210']);
    $this->getJson('/api/v1/about')->assertJsonPath('data.sign_up_open', false)->assertJsonPath('data.support_phone', '9876543210')->assertJsonMissingPath('data.invitation_hours');
    $this->postJson('/api/v1/register', registration())->assertForbidden()->assertJsonPath('code', 'sign_up_closed');
    expect(Tenant::count())->toBe(0);
});

it('does not change an existing business when its industry is edited', function () {
    $tenant = tenantOf(registerBusiness('stationery'));
    $before = app(ConfigResolver::class)->for($tenant)->modules;
    Industry::where('key', 'stationery')->sole()->modules()->syncWithoutDetaching([Module::where('key', 'serial_numbers')->value('id') => ['on_by_default' => true]]);
    app(Catalogue::class)->touch();
    expect(app(ConfigResolver::class)->for($tenant)->modules)->toBe($before);
});
