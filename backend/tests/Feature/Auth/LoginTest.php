<?php

use App\Modules\Audit\Models\LoginEvent;
use App\Modules\Identity\Models\Session;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\TenantStatus;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->tenant = makeTenant();
    $this->user = makeUser($this->tenant, ['email' => 'owner@shop.test', 'mobile' => '9876543210']);
    $this->login = fn (string $login, string $password = 'Secret123') => $this->postJson('/api/v1/auth/login', compact('login', 'password'));
    // Each request in a test must read the user afresh, as a real one does.
    $this->fresh = fn () => Auth::forgetGuards();
});

it('signs in by email or by mobile in any form', function (string $login) {
    ($this->login)($login)->assertOk()->assertJsonPath('data.id', $this->user->id)->assertJsonMissingPath('data.password');
    ($this->fresh)();
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'owner@shop.test');
})->with(['owner@shop.test', 'OWNER@Shop.test', '9876543210', '+91 98765 43210']);

it('gives the same answer for a wrong password and an unknown person', function () {
    $wrong = ($this->login)('owner@shop.test', 'nope')->assertUnprocessable()->json();
    $unknown = ($this->login)('ghost@shop.test', 'nope')->assertUnprocessable()->json();
    expect($wrong)->toBe($unknown);
    expect(asTenant($this->tenant, fn () => LoginEvent::pluck('outcome')->all()))->toBe(['failed']);
});

it('locks after five failures, whichever way the login is typed', function () {
    foreach (['owner@shop.test', '9876543210', '+919876543210', 'owner@shop.test', '9876543210'] as $login) {
        ($this->login)($login, 'nope')->assertUnprocessable();
    }
    ($this->login)('owner@shop.test')->assertTooManyRequests()->assertJsonPath('code', 'too_many_attempts');
});

it('asks a guest to sign in', fn () => $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated'));

it('makes a new staff member change the password first', function () {
    Route::middleware(['api', 'tenant'])->get('/api/v1/probe', fn () => ['ok' => true]);
    asTenant($this->tenant, fn () => $this->user->update(['must_change_password' => true]));
    ($this->login)('owner@shop.test')->assertOk();
    ($this->fresh)();
    $this->getJson('/api/v1/probe')->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->postJson('/api/v1/auth/change-password', ['current_password' => 'Secret123', 'password' => 'Changed456', 'password_confirmation' => 'Changed456'])->assertOk();
    ($this->fresh)();
    $this->getJson('/api/v1/probe')->assertOk();
});

it('ends an open session when the person is deactivated', function () {
    ($this->login)('owner@shop.test')->assertOk();
    asTenant($this->tenant, fn () => $this->user->membership->update(['status' => 'inactive']));
    ($this->fresh)();
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('stops an open session when the business is suspended or its trial ends', function (Closure $change, string $code) {
    ($this->login)('owner@shop.test')->assertOk();
    $change($this->tenant);
    ($this->fresh)();
    $this->getJson('/api/v1/auth/me')->assertForbidden()->assertJsonPath('code', $code);
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
})->with([
    'suspended' => [fn ($t) => $t->update(['status' => TenantStatus::Suspended]), 'tenant_suspended'],
    'trial ended' => [fn ($t) => subscribe($t, ['starts_on' => '2020-01-01', 'trial_days' => 14]), 'trial_ended'],
]);

it('lists and ends only a person\'s own sessions', function () {
    $other = makeUser($this->tenant);
    $row = fn (string $id, int $user) => Session::create(['id' => $id, 'user_id' => $user, 'payload' => '', 'last_activity' => time()]);
    $mine = $row('mine', $this->user->id);
    $theirs = $row('theirs', $other->id);

    $this->actingAs($this->user);
    $this->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(1, 'data')->assertDontSee('"mine"');
    $this->deleteJson('/api/v1/auth/sessions/'.$theirs->publicId())->assertNotFound();
    $this->deleteJson('/api/v1/auth/sessions/'.$mine->publicId())->assertNoContent();
    expect(Session::pluck('id')->all())->toBe(['theirs']);
});

it('resets a forgotten password and ends every session', function () {
    Notification::fake();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@shop.test'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'owner@shop.test'])->assertOk();
    Notification::assertCount(1);
    Session::create(['id' => 's', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);

    Notification::assertSentTo($this->user, ResetPassword::class, function ($n) {
        $body = ['token' => $n->token, 'email' => 'owner@shop.test', 'password' => 'Brandnew789', 'password_confirmation' => 'Brandnew789'];
        $this->postJson('/api/v1/auth/reset-password', $body)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $body)->assertUnprocessable();

        return true;
    });
    expect(Session::count())->toBe(0);
    ($this->login)('owner@shop.test', 'Brandnew789')->assertOk();
});

it('verifies an email from its signed link only', function () {
    $args = ['id' => $this->user->id, 'hash' => sha1('owner@shop.test')];
    $this->get(route('verification.verify', $args))->assertForbidden();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), $args))->assertRedirect();
    expect(asTenant($this->tenant, fn () => $this->user->fresh()->hasVerifiedEmail()))->toBeTrue();
});

it('looks up records in the URL inside the business only', function () {
    Route::middleware(['api', 'tenant'])->get('/api/v1/probe/{user}', fn (User $user) => ['id' => $user->id]);
    $stranger = makeUser(makeTenant());
    $this->actingAs($this->user);
    $this->getJson('/api/v1/probe/'.$this->user->id)->assertOk();
    $this->getJson('/api/v1/probe/'.$stranger->id)->assertNotFound();
});
