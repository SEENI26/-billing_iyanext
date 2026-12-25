<?php

use App\Modules\Access\Models\Role;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness();
    $this->tenant = tenantOf($this->owner);
    $this->cashier = asTenant($this->tenant, fn () => Role::where('key', 'cashier')->value('id'));
    $this->mail = fn () => app('mailer')->getSymfonyTransport()->messages()->last()?->getOriginalMessage();
    $this->lastLink = fn () => preg_match('~/invitation#(\w+)~', (string) ($this->mail)()?->getHtmlBody(), $found) ? $found[1] : null;
    $this->invite = function (array $data = []) {
        // Whoever used this browser last is gone.
        $this->flushSession();
        $this->response = $this->actingAs($this->owner)->postJson('/api/v1/invitations', $data + ['name' => 'Ravi', 'email' => 'Ravi@Shop.test', 'role_id' => $this->cashier]);
        $this->token = ($this->lastLink)();
        Auth::guard('web')->logout();

        return $this->response;
    };
    $this->accept = fn (string $password = 'Mine12345', ?string $token = null) => $this->postJson('/api/v1/auth/invitations/accept', ['token' => $token ?? $this->token, 'password' => $password, 'password_confirmation' => $password]);
    $this->check = fn (?string $token = null) => $this->postJson('/api/v1/auth/invitations/check', ['token' => $token ?? $this->token]);
    $this->invitation = fn () => asTenant($this->tenant, fn () => Invitation::latest('id')->first());
});

it('lets a new person in with a password only they know', function () {
    ($this->invite)(['mobile' => '98765 00000', 'login_id' => 'ravi'])->assertCreated()->assertJsonPath('email_sent', true)->assertJsonPath('data.state', 'sent')->assertJsonMissingPath('data.token_hash');
    ($this->check)()->assertOk()->assertJsonPath('data.business', $this->tenant->business_name)->assertJsonPath('data.has_account', false)->assertJsonPath('data.email', 'ravi@shop.test');
    ($this->accept)()->assertOk()->assertJsonPath('signed_in', true)->assertJsonPath('data.login_id', 'ravi')->assertJsonPath('data.must_change_password', false)->assertJsonPath('data.email_verified', true);
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.business.public_code', $this->tenant->public_code);
    asTenant($this->tenant, function () {
        expect(User::where('email', 'ravi@shop.test')->sole()->roles->sole()->key)->toBe('cashier')
            ->and(AuditLog::whereIn('action', ['staff.invited', 'staff.joined'])->orderBy('id')->pluck('action')->all())->toBe(['staff.joined', 'staff.invited', 'staff.joined']);
    });
});

it('works once', function () {
    ($this->invite)();
    ($this->accept)()->assertOk();
    ($this->accept)()->assertUnprocessable()->assertJsonPath('code', 'invitation_used');
    expect(asTenant($this->tenant, fn () => Membership::count()))->toBe(2);
});

it('is refused when it has run out, was cancelled or was replaced', function () {
    ($this->invite)();
    $first = $this->token;
    ($this->invite)();
    ($this->accept)(token: $first)->assertJsonPath('code', 'invitation_invalid');

    $this->travel(73)->hours();
    ($this->accept)()->assertJsonPath('code', 'invitation_expired');
    $this->travelBack();

    $this->actingAs($this->owner)->deleteJson('/api/v1/invitations/'.($this->invitation)()->id)->assertNoContent();
    ($this->check)()->assertJsonPath('code', 'invitation_invalid');
    ($this->check)('nonsense')->assertJsonPath('code', 'invitation_invalid');
});

it('ends the earlier link when it is sent again', function () {
    ($this->invite)();
    $old = $this->token;
    $this->actingAs($this->owner)->postJson('/api/v1/invitations/'.($this->invitation)()->id.'/resend')->assertOk()->assertJsonPath('email_sent', true);
    ($this->check)($old)->assertJsonPath('code', 'invitation_invalid');
    ($this->check)(($this->lastLink)())->assertOk();
});

it('asks someone who has an account for their own password, and changes nothing else of theirs', function () {
    $elsewhere = tenantOf(registerBusiness());
    $person = makeUser($elsewhere, ['email' => 'ravi@shop.test', 'name' => 'Ravi Kumar']);
    asTenant($elsewhere, fn () => $person->forceFill(['email_verified_at' => now()])->save());
    ($this->invite)(['name' => 'Someone else', 'mobile' => '9000000009'])->assertCreated();
    ($this->check)()->assertJsonPath('data.has_account', true);
    ($this->accept)('Wrong12345')->assertJsonValidationErrors('password');
    ($this->accept)('Secret123')->assertOk()->assertJsonPath('data.name', 'Ravi Kumar')->assertJsonPath('data.can_switch_business', true)->assertJsonPath('data.business.public_code', $this->tenant->public_code);
    expect(User::withoutGlobalScopes()->find($person->id)->mobile)->toBe($person->mobile);
});

it('gives an unproven account to the person the email belongs to', function () {
    // Someone else made this account and knows its password.
    makeUser(tenantOf(registerBusiness()), ['email' => 'ravi@shop.test']);
    ($this->invite)();
    ($this->check)()->assertJsonPath('data.has_account', false);
    ($this->accept)('Mine12345')->assertOk();
    Auth::guard('web')->logout();
    $this->postJson('/api/v1/auth/login', ['login' => 'ravi@shop.test', 'password' => 'Secret123'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', ['login' => 'ravi@shop.test', 'password' => 'Mine12345'])->assertOk();
});

it('leaves out a mobile number that someone else has taken since', function () {
    ($this->invite)(['mobile' => '9000000001']);
    makeUser(tenantOf(registerBusiness()), ['mobile' => '9000000001']);
    ($this->accept)()->assertOk()->assertJsonPath('data.mobile', null);
});

it('brings back someone who left, and refuses someone who is here', function () {
    ($this->invite)();
    ($this->accept)()->assertOk();
    Auth::guard('web')->logout();
    ($this->invite)()->assertJsonValidationErrors('email');
    asTenant($this->tenant, fn () => User::where('email', 'ravi@shop.test')->sole()->membership->update(['status' => 'inactive']));
    ($this->invite)()->assertCreated();
    ($this->accept)()->assertOk();
    expect(asTenant($this->tenant, fn () => Membership::where('status', 'active')->count()))->toBe(2);
});

it('counts against the user limit while it is open', function () {
    subscribe($this->tenant, ['limits' => ['users' => 2]]);
    ($this->invite)()->assertCreated();
    ($this->invite)(['email' => 'another@shop.test'])->assertUnprocessable()->assertJsonPath('code', 'user_limit_reached');
    // It is the same place when the person comes.
    $id = ($this->invitation)()->id;
    $token = asTenant($this->tenant, fn () => app(InvitationService::class)->issue(Invitation::find($id)));
    ($this->accept)(token: $token)->assertOk();
});

it('does not let anyone give a role that holds more than theirs', function () {
    $manager = staffMember($this->owner, ['users.view', 'users.create']);
    $owner = asTenant($this->tenant, fn () => Role::where('is_owner', true)->value('id'));
    $this->actingAs($manager)->postJson('/api/v1/invitations', ['name' => 'X', 'email' => 'x@shop.test', 'role_id' => $owner])->assertForbidden();
    ($this->invite)(['role_id' => $owner])->assertCreated();
    $this->flushSession();
    $this->actingAs($manager)->postJson('/api/v1/invitations/'.($this->invitation)()->id.'/resend')->assertForbidden();
});

it('cannot be accepted while the business is suspended', function () {
    ($this->invite)();
    $this->tenant->update(['status' => 'suspended']);
    ($this->accept)()->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
});

it('keeps the invitation and says so when the email cannot be sent', function () {
    Mail::shouldReceive('mailer')->andThrow(new RuntimeException('No connection'));
    $this->actingAs($this->owner)->postJson('/api/v1/invitations', ['name' => 'Ravi', 'email' => 'ravi@shop.test', 'role_id' => $this->cashier])
        ->assertCreated()->assertJsonPath('email_sent', false)->assertJsonPath('data.state', 'not_sent');
});

it('keeps the link out of the database, the queue and every answer', function () {
    ($this->invite)();
    $everything = '';
    foreach (DB::select('select table_name as t from information_schema.tables where table_schema = database()') as $table) {
        $everything .= json_encode(DB::table($table->t)->get());
    }
    expect($this->token)->toHaveLength(64)->and($everything)->not->toContain($this->token)
        ->and($everything)->toContain(hash('sha256', $this->token))
        ->and($this->response->getContent())->not->toContain($this->token, hash('sha256', $this->token))
        ->and($this->actingAs($this->owner)->getJson('/api/v1/invitations')->getContent())->not->toContain(hash('sha256', $this->token));
});

it('writes the email in the person\'s language', function () {
    $this->actingAs($this->owner)->postJson('/api/v1/invitations', ['name' => 'Ravi', 'email' => 'ravi@shop.test', 'role_id' => $this->cashier, 'language' => 'ta'])->assertCreated();
    $mail = ($this->mail)();
    expect($mail->getSubject())->toContain('அழைப்பு')->and($mail->getHtmlBody())->toContain('/invitation#');
});

it('keeps a role that an open invitation gives', function () {
    $role = $this->actingAs($this->owner)->postJson('/api/v1/roles', ['name' => 'Packer', 'permissions' => []])->json('data.id');
    ($this->invite)(['role_id' => $role]);
    $this->actingAs($this->owner)->deleteJson("/api/v1/roles/$role")->assertJsonPath('code', 'role_in_use');
    $this->deleteJson('/api/v1/invitations/'.($this->invitation)()->id)->assertNoContent();
    $this->deleteJson("/api/v1/roles/$role")->assertNoContent();
});
