<?php

use Database\Seeders\CatalogueSeeder;
use Symfony\Component\Finder\Finder;

it('answers in Tamil before and after sign-in', function () {
    $this->seed(CatalogueSeeder::class);
    $this->postJson('/api/v1/auth/login', ['login' => 'x@x.test', 'password' => 'x'], ['Accept-Language' => 'ta'])->assertJsonPath('errors.login.0', 'உள்நுழைவு விவரங்கள் சரியில்லை.');
    $this->postJson('/api/v1/register', [], ['Accept-Language' => 'ta'])->assertJsonPath('errors.business_name.0', 'இதை நிரப்பவும்.');
    $this->actingAs(registerBusiness('medical'));
    $this->patchJson('/api/v1/auth/me', ['language' => 'ta'])->assertOk()->assertJsonPath('data.language', 'ta');
    $this->putJson('/api/v1/settings/modules/sales', ['enabled' => false], ['Accept-Language' => 'en'])->assertJsonPath('message', 'இந்தப் பகுதி எப்போதும் இயக்கத்தில் இருக்கும்.');
});

it('has a Tamil message for everything a business can be told', function () {
    $ta = json_decode(file_get_contents(lang_path('ta.json')), true);
    $missing = [];
    foreach (Finder::create()->files()->in(app_path())->notPath('Modules/Platform')->name('*.php') as $file) {
        preg_match_all("/__\('((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $found);
        $missing = [...$missing, ...array_diff($found[1], array_keys($ta))];
    }
    expect($missing)->toBe([]);
});

it('shows each industry\'s bill columns on the sign-up form', function () {
    $this->seed(CatalogueSeeder::class);
    $medical = collect($this->getJson('/api/v1/industries')->assertOk()->json('data'))->firstWhere('key', 'medical');
    expect(array_column($medical['columns'], 'key'))->toContain('batch', 'expiry');
});
