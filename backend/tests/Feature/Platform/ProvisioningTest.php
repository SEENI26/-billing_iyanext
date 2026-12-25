<?php

use App\Modules\Access\Models\Role;
use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Session;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->admin = PlatformAdmin::create(['name' => 'Asha', 'email' => 'asha@platform.test', 'password' => 'Platform12345']);
    $this->actingAs($this->admin, 'platform');
    $this->new = fn (array $change = []) => $this->postJson('/api/v1/platform/businesses', $change + registration());
    $this->draft = function (array $change = []) {
        $this->id = ($this->new)($change)->assertCreated()->json('data.id');
        $this->url = "/api/v1/platform/businesses/$this->id";

        return $this->tenant = Tenant::find($this->id);
    };
    $this->industry = fn (string $key) => $this->putJson("$this->url/industry", ['industry_id' => Industry::where('key', $key)->value('id')]);
    $this->show = fn () => $this->getJson($this->url)->assertOk()->json('data');
    $this->chosen = fn () => collect(($this->show)()['modules'])->where('chosen', true)->where('is_core', false)->pluck('key')->all();
    $this->ready = function (array $subscription = []) {
        ($this->draft)();
        ($this->industry)('stationery')->assertNoContent();
        $this->putJson("$this->url/owner", ['name' => 'Kavitha', 'email' => 'kavitha@shop.test'])->assertOk();
        $this->putJson("$this->url/subscription", $subscription + ['plan_id' => Plan::where('is_default', true)->value('id')])->assertNoContent();
    };
    $this->open = function () {
        ($this->ready)();
        $this->postJson("$this->url/submit")->assertNoContent();
        $this->postJson("$this->url/activate")->assertOk();

        return acceptAsOwner($this->tenant, asTenant($this->tenant, fn () => Invitation::sole()));
    };
});

it('checks what is typed about a business', function (array $change, string $field) {
    ($this->new)($change)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(Tenant::count())->toBe(0);
})->with([
    'code too short' => [['business_code' => 'A1'], 'business_code'],
    'code with spaces' => [['business_code' => 'MY SHOP'], 'business_code'],
    'unknown time zone' => [['timezone' => 'Mars/Base'], 'timezone'],
    'unknown currency' => [['currency' => 'XYZ'], 'currency'],
    'GSTIN of another state' => [['gstin' => '29AAPFU0939F1ZR'], 'gstin'],
    'bad PIN code' => [['pin_code' => '012345'], 'pin_code'],
]);

it('gives a business a code of its own when none is typed', function () {
    ($this->draft)();
    expect($this->tenant->business_code)->toBe($this->tenant->public_code)->and($this->tenant->currency)->toBe('INR')->and($this->tenant->timezone)->toBe('Asia/Kolkata');
});

it('says what is still missing, step by step, and does not let it go on', function () {
    ($this->draft)();
    expect(array_keys(array_filter(($this->show)()['checklist'])))->toBe(['industry', 'owner', 'subscription']);
    $this->postJson("$this->url/submit")->assertUnprocessable()->assertJsonPath('code', 'setup_incomplete')->assertJsonValidationErrors(['industry', 'owner', 'subscription']);
    expect($this->tenant->fresh()->status->value)->toBe('draft');

    ($this->industry)('grocery');
    $small = Plan::create(['key' => 'small', 'name' => 'Small', 'includes_all_modules' => false]);
    $this->putJson("$this->url/subscription", ['plan_id' => $small->id])->assertNoContent();
    expect(($this->show)()['checklist']['modules'])->toContain('is not part of this plan');
});

it('starts afresh when the industry is changed before activation, and only offers more afterwards', function () {
    $owner = ($this->open)();
    $before = ($this->chosen)();
    asTenant($this->tenant, fn () => TenantSetting::where('group', 'invoice')->sole()->update(['value' => ['footer' => 'Thank you'] + TenantSetting::where('group', 'invoice')->sole()->value]));
    ($this->industry)('solar')->assertNoContent();
    expect(($this->chosen)())->toBe($before);
    $survey = collect(($this->show)()['modules'])->firstWhere('key', 'site_survey');
    expect($survey['offered'])->toBeTrue()->and($survey['chosen'])->toBeFalse();
    asTenant($this->tenant, fn () => expect(TenantSetting::where('group', 'invoice')->sole()->value['footer'])->toBe('Thank you'));

    ($this->draft)(['email' => 'second@shop.test']);
    ($this->industry)('solar');
    ($this->industry)('stationery');
    expect(($this->chosen)())->not->toContain('site_survey');
});

it('opens with roles, dates and limits, and sends the owner one link', function () {
    ($this->ready)(['limits' => ['users' => 3], 'trial_days' => 30]);
    expect(asTenant($this->tenant, fn () => Role::count()))->toBe(0);
    $this->postJson("$this->url/submit")->assertNoContent();
    $this->postJson("$this->url/activate")->assertOk()->assertJsonPath('data.email_sent', true);
    $data = ($this->show)();
    $today = now('Asia/Kolkata');
    expect($data)->toMatchArray(['status' => 'active', 'state' => 'trial', 'checklist' => null])
        ->and($data['subscription'])->toMatchArray(['starts_on' => $today->toDateString(), 'trial_ends_on' => $today->addDays(30)->toDateString()])
        ->and($data['usage']['users'])->toBe(['used' => 1, 'limit' => 3])
        ->and($data['owner']['state'])->toBe('sent')
        ->and(asTenant($this->tenant, fn () => Role::where('is_owner', true)->count()))->toBe(1);
    // Twice at once, or by a second administrator, it happens once.
    $this->postJson("$this->url/activate")->assertStatus(409);
    $this->putJson("$this->url/owner", ['name' => 'Someone', 'email' => 'else@shop.test'])->assertUnprocessable()->assertJsonPath('code', 'already_activated');
});

it('activates even when the email cannot be sent, and says so', function () {
    ($this->ready)();
    $this->postJson("$this->url/submit");
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    $this->postJson("$this->url/activate")->assertOk()->assertJsonPath('data.email_sent', false);
    expect(($this->show)())->toMatchArray(['status' => 'active'])->and(($this->show)()['owner']['state'])->toBe('not_sent');
    config(['mail.default' => 'array']);
    $invitation = ($this->show)()['owner']['id'];
    $this->postJson("$this->url/invitations/$invitation/resend")->assertOk()->assertJsonPath('email_sent', true);
});

it('keeps the currency once amounts may be stored in it', function () {
    ($this->draft)();
    $this->putJson("$this->url/profile", ['currency' => 'SGD', 'timezone' => 'Asia/Singapore'])->assertNoContent();
    expect($this->tenant->fresh()->currency)->toBe('SGD');
    ($this->open)();
    $this->putJson("$this->url/profile", ['currency' => 'SGD'])->assertUnprocessable()->assertJsonPath('code', 'currency_fixed');
    $this->putJson("$this->url/profile", ['timezone' => 'Asia/Dubai'])->assertNoContent();
});

it('ends the sessions of people with nowhere else to work, and leaves the others signed in', function () {
    $owner = ($this->open)();
    $other = tenantOf(registerBusiness());
    $both = makeUser($this->tenant);
    asTenant($other, fn () => DB::table('tenant_user_memberships')->insert(['tenant_id' => $other->id, 'user_id' => $both->id, 'status' => 'active']));
    foreach ([$owner, $both] as $person) {
        DB::table('sessions')->insert(['id' => "s$person->id", 'user_id' => $person->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
    $this->postJson("$this->url/suspend", ['reason' => 'Unpaid for months'])->assertNoContent();
    expect(Session::whereIn('user_id', [$owner->id, $both->id])->pluck('user_id')->all())->toBe([$both->id]);
});

it('brings a business back from the archive in two steps', function () {
    ($this->open)();
    $this->postJson("$this->url/archive")->assertNoContent();
    $this->postJson("$this->url/activate")->assertStatus(409);
    $this->postJson("$this->url/restore")->assertNoContent();
    expect(($this->show)()['state'])->toBe('suspended');
    $this->postJson("$this->url/activate")->assertOk();
    expect(($this->show)()['state'])->toBe('trial');

    ($this->draft)(['email' => 'x@shop.test']);
    $this->postJson("$this->url/archive");
    $this->postJson("$this->url/restore");
    expect(($this->show)()['state'])->toBe('draft');
});

it('checks the dates of a subscription', function () {
    ($this->ready)();
    $yesterday = now('Asia/Kolkata')->subDay()->toDateString();
    $this->putJson("$this->url/subscription", ['ends_on' => $yesterday])->assertJsonValidationErrors('ends_on');
    $this->putJson("$this->url/subscription", ['starts_on' => now()->addDays(20)->toDateString(), 'ends_on' => now()->addDays(10)->toDateString()])->assertJsonValidationErrors('ends_on');
    $this->postJson("$this->url/subscription/renew", ['ends_on' => null])->assertUnprocessable();
    $this->putJson("$this->url/subscription", ['limits' => ['wishes' => 3]])->assertJsonValidationErrors('limits');
    $this->postJson("$this->url/submit");
    $this->postJson("$this->url/activate");
    $this->putJson("$this->url/subscription", ['starts_on' => null])->assertJsonValidationErrors('starts_on');
    $this->postJson("$this->url/subscription/renew", ['starts_on' => now()->addDays(20)->toDateString(), 'ends_on' => null])->assertJsonValidationErrors('starts_on');
    $this->postJson("$this->url/subscription/renew", ['ends_on' => now()->addYear()->toDateString()])->assertNoContent();
    expect(($this->show)()['periods'])->toHaveCount(2)->and(($this->show)()['state'])->toBe('active');
});

it('keeps a logo, and logs who changed it', function () {
    Storage::fake('local');
    ($this->draft)();
    $this->get("$this->url/logo")->assertNotFound();
    $this->postJson("$this->url/logo", ['image' => UploadedFile::fake()->image('logo.jpg', 900, 300)])->assertNoContent();
    $this->get("$this->url/logo")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->postJson("$this->url/logo", ['image' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml')])->assertUnprocessable();
    $this->deleteJson("$this->url/logo")->assertNoContent();
    expect(($this->show)()['has_logo'])->toBeFalse()->and(PlatformAuditLog::pluck('action')->all())->toBe(['business.created', 'business.logo_changed', 'business.logo_removed']);
});

it('manages the people of a business without ever seeing a password or link', function () {
    $owner = ($this->open)();
    $cashier = asTenant($this->tenant, fn () => Role::where('key', 'cashier')->value('id'));
    $manager = asTenant($this->tenant, fn () => Role::where('key', 'manager')->value('id'));
    $id = $this->postJson("$this->url/invitations", ['name' => 'Ravi', 'email' => 'ravi@shop.test', 'role_id' => $cashier])->assertCreated()->assertJsonPath('email_sent', true)->json('data.id');
    $this->postJson("$this->url/invitations/$id/resend")->assertOk();
    $people = $this->getJson("$this->url/users")->assertOk()->assertJsonCount(1, 'data.users')->assertJsonCount(1, 'data.invitations');
    expect($people->getContent())->not->toContain('token')->not->toContain('password');
    $ravi = acceptAsOwner($this->tenant, asTenant($this->tenant, fn () => Invitation::find($id)));

    $this->putJson("$this->url/users/$ravi->id", ['role_id' => $manager])->assertOk()->assertJsonPath('data.role.name', 'Manager');
    $this->putJson("$this->url/users/$owner->id", ['is_active' => false])->assertUnprocessable()->assertJsonPath('code', 'last_owner');
    $this->postJson("$this->url/users/$ravi->id/password-link")->assertNoContent();
    $this->postJson("$this->url/users/$ravi->id/password-link")->assertTooManyRequests();
    $this->deleteJson("$this->url/users/$ravi->id/sessions")->assertNoContent();
    $this->putJson("$this->url/users/$ravi->id", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    // A person, an invitation or a role of another business is not found here.
    $stranger = registerBusiness();
    $this->putJson("$this->url/users/$stranger->id", ['is_active' => false])->assertNotFound();
    $this->postJson("$this->url/users/$stranger->id/password-link")->assertNotFound();
    $theirs = asTenant(tenantOf($stranger), fn () => [Role::value('id'), Invitation::value('id')]);
    $this->putJson("$this->url/users/$ravi->id", ['role_id' => $theirs[0]])->assertJsonValidationErrors('role_id');
    $this->deleteJson("$this->url/invitations/$theirs[1]")->assertNotFound();
});

it('undoes the whole activation when any part of it fails', function () {
    ($this->ready)();
    $this->postJson("$this->url/submit");
    Role::creating(fn ($role) => $role->key === 'cashier' ? throw new RuntimeException('disk full') : null);
    expect(fn () => app(Lifecycle::class)->activate($this->tenant->fresh()))->toThrow(RuntimeException::class);
    expect($this->tenant->fresh()->status->value)->toBe('pending')->and(asTenant($this->tenant, fn () => Role::count()))->toBe(0)->and(User::withoutGlobalScopes()->count())->toBe(0);
});
