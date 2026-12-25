<?php

use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\Platform\Models\PlatformAdmin;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->admin = PlatformAdmin::create(['name' => 'Asha', 'email' => 'asha@platform.test', 'password' => 'Platform12345']);
    $this->actingAs($this->admin, 'platform');
    $this->settings = ['sign_up_open' => true, 'invitation_hours' => 72, 'expiry_warning_days' => 14, 'support_email' => null, 'support_phone' => null];
});

it('changes the platform\'s settings and logs only what changed', function () {
    $this->getJson('/api/v1/platform/settings')->assertOk()->assertExactJson(['data' => $this->settings]);
    $this->putJson('/api/v1/platform/settings', ['invitation_hours' => 24, 'support_phone' => '98765 43210'] + $this->settings)->assertOk()->assertJsonPath('data.invitation_hours', 24);
    $this->putJson('/api/v1/platform/settings', ['invitation_hours' => 24, 'support_phone' => '98765 43210'] + $this->settings)->assertOk();
    expect(PlatformAuditLog::where('action', 'platform.settings_changed')->sole())->before->toEqual(['invitation_hours' => 72, 'support_phone' => null])->after->toEqual(['invitation_hours' => 24, 'support_phone' => '98765 43210']);
    $this->putJson('/api/v1/platform/settings', ['invitation_hours' => 0, 'support_email' => 'nobody', 'support_phone' => 'call me'] + $this->settings)->assertUnprocessable()->assertJsonValidationErrors(['invitation_hours', 'support_email', 'support_phone']);
});

it('tells a shut-out business whom to call', function () {
    $this->putJson('/api/v1/platform/settings', ['support_phone' => '98765 43210'] + $this->settings)->assertOk();
    $owner = registerBusiness();
    tenantOf($owner)->update(['status' => 'suspended']);
    $this->flushSession()->actingAs($owner, 'web');
    expect($this->getJson('/api/v1/tenant/config')->assertForbidden()->json('message'))->toContain('98765 43210');
});

it('lists an administrator\'s own sign-ins and ends one', function () {
    $other = PlatformAdmin::create(['name' => 'B', 'email' => 'b@platform.test', 'password' => 'Platform12345']);
    foreach (['laptop' => $this->admin->id, 'theirs' => $other->id] as $id => $admin) {
        DB::table('platform_sessions')->insert(['id' => $id, 'user_id' => $admin, 'ip_address' => '10.0.0.1', 'user_agent' => 'Test', 'payload' => '', 'last_activity' => now()->timestamp]);
    }
    $list = $this->getJson('/api/v1/platform/auth/sessions')->assertOk()->assertJsonCount(1, 'data');
    expect($list->getContent())->not->toContain('laptop');
    $this->deleteJson('/api/v1/platform/auth/sessions/'.hash('sha256', 'theirs'))->assertNotFound();
    $this->deleteJson('/api/v1/platform/auth/sessions/'.$list->json('data.0.id'))->assertNoContent();
    expect(DB::table('platform_sessions')->pluck('id')->all())->toBe(['theirs']);
});

it('keeps the newest backups, and none that failed', function () {
    Storage::fake('local');
    $name = config('database.connections.mysql.database');
    foreach (range(10, 14) as $day) {
        Storage::disk('local')->put("backups/$name-202001$day-013000.sql.gz", 'old');
    }
    Storage::disk('local')->put('backups/another-20200101-013000.sql.gz', 'not ours');
    $this->artisan('backup:database', ['--keep' => 3])->assertSuccessful();
    $files = Storage::disk('local')->files('backups');
    expect($files)->toHaveCount(4)->toContain('backups/another-20200101-013000.sql.gz', "backups/$name-20200114-013000.sql.gz")->not->toContain("backups/$name-20200112-013000.sql.gz");

    config(['database.connections.mysql.dump_binary' => '/usr/bin/false']);
    $this->artisan('backup:database', ['--keep' => 1])->assertFailed();
    expect(Storage::disk('local')->files('backups'))->toBe($files);
});

it('keeps the earlier backups when the new one did not reach the disk whole', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $earlier = 'backups/'.config('database.connections.mysql.database').'-20200101-013000.sql.gz';
    $disk->put($earlier, 'old');
    // Says that all went well, but part of what was written is gone, as on a full disk.
    $disk->put('dump.sh', "#!/bin/sh\nhead -c 3000000 /dev/urandom | base64\nfor part in '{$disk->path('backups')}'/*.part; do : > \"\$part\"; done\necho '-- Dump completed'\n");
    chmod($disk->path('dump.sh'), 0700);
    config(['database.connections.mysql.dump_binary' => $disk->path('dump.sh')]);

    $this->artisan('backup:database', ['--keep' => 1])->assertFailed();

    expect($disk->files('backups'))->toBe([$earlier]);
});
