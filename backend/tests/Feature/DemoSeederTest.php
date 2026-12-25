<?php

use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\DemoSeeder;

it('seeds a demo business whose owner and cashier can sign in, and runs again without a second copy', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $demo = Tenant::where('business_code', DemoSeeder::CODE)->sole();
    expect($demo->status->value)->toBe('active')->and($demo->industry_id)->toBe(Industry::where('key', 'stationery')->value('id'));
    expect(asTenant($demo, fn () => User::count()))->toBe(2);

    foreach ([DemoSeeder::OWNER['email'], DemoSeeder::CASHIER['email']] as $email) {
        $this->postJson('/api/v1/auth/login', ['login' => $email, 'password' => DemoSeeder::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/logout');
    }
});
