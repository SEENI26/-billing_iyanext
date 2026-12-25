<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\Isolation\IsolationCases;

it('has an isolation case for every business route', function () {
    expect(IsolationCases::missing(Route::getRoutes()))->toBe([]);
});

it('would notice a business route without one', function () {
    Route::middleware('tenant')->get('/api/v1/forgotten', fn () => [])->name('forgotten');
    expect(IsolationCases::missing(Route::getRoutes()))->toBe(['forgotten']);
});

it('puts every api route behind a sign-in unless it is meant to be public', function () {
    $public = ['health', 'about', 'register', 'auth.login', 'auth.forgot-password', 'auth.reset-password', 'auth.invitations.check', 'auth.invitations.accept', 'verification.verify', 'industries', 'states', 'platform.csrf', 'platform.login'];
    $open = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1') && ! array_intersect(['tenant', 'auth:web', 'auth:platform'], $r->gatherMiddleware()))
        ->map(fn ($r) => $r->getName() ?? $r->uri())->values()->all();
    expect($open)->toEqualCanonicalizing($public);
});

it('documents every api route', function () {
    $file = tempnam(sys_get_temp_dir(), 'api');
    Artisan::call('scramble:export', ['--path' => $file]);
    $paths = json_decode(file_get_contents($file), true)['paths'];
    unlink($file);
    $documented = [];
    foreach ($paths as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            $documented[] = strtoupper($method).' '.preg_replace('/\{\w+\??\}/', '{}', ltrim($path, '/'));
        }
    }
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v1')) {
            $key = $route->methods()[0].' '.preg_replace('/\{\w+\??\}/', '{}', substr($route->uri(), strlen('api/v1/')));
            expect(in_array($key, $documented))->toBeTrue("$key is not documented");
        }
    }
});
