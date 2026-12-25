<?php

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

class CountPeopleJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        Cache::put('seen', [app(TenantContext::class)->id(), User::pluck('name')->all()]);
    }
}

it('runs a queued job for the business that queued it', function () {
    [$a, $b] = [makeTenant(), makeTenant()];
    makeUser($a, ['name' => 'In A']);
    makeUser($b, ['name' => 'In B']);
    asTenant($a, function () {
        CountPeopleJob::dispatch()->onConnection('database');
    });
    app(TenantContext::class)->clear();

    // The worker was last busy with B.
    asTenant($b, function () use ($b) {
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);
        expect(app(TenantContext::class)->id())->toBe($b->id);
    });
    expect(Cache::get('seen'))->toBe([$a->id, ['In A']]);
});
