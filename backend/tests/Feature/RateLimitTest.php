<?php

use Illuminate\Support\Facades\Route;

it('counts each route on its own, so looking around does not use up the sign-up allowance', function () {
    foreach (range(1, 12) as $_) {
        $this->getJson('/api/v1/industries')->assertOk();
    }

    $this->postJson('/api/v1/register', [])->assertUnprocessable();
});

it('still stops a visitor who keeps registering', function () {
    foreach (range(1, 10) as $_) {
        $this->postJson('/api/v1/register', [])->assertUnprocessable();
    }

    $this->postJson('/api/v1/register', [])->assertTooManyRequests();
});

it('gives every rate limit a counter name of its own', function () {
    $names = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn ($route) => $route->gatherMiddleware())
        ->filter(fn ($name) => is_string($name) && str_starts_with($name, 'throttle:'));

    expect($names)->not->toBeEmpty()
        ->and($names->reject(fn ($name) => substr_count($name, ',') === 2)->all())->toBe([]);
});
