<?php

namespace App\Modules\Import;

use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Works through a file in small steps, so a stopped worker loses nothing and repeats nothing. */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** After this many seconds the rest is left to a new job, so other businesses get their turn. */
    private const TURN = 20;

    public function __construct(private int $id) {}

    public function handle(ImportService $imports, BusinessAccess $access, TenantContext $context): void
    {
        if ($access->problem($context->get())) {
            // The business was shut while the file waited its turn.
            $this->failed(null);

            return;
        }
        $by = ImportRun::findOrFail($this->id)->user;
        $guard = Auth::guard('web');
        $before = [$guard->hasUser() ? $guard->user() : null, app()->getLocale()];
        // Movements and the activity log name the person who sent the file.
        $guard->setUser($by);
        app()->setLocale($by->language);

        try {
            $start = microtime(true);
            while ($imports->work($this->id)) {
                if (microtime(true) - $start > self::TURN) {
                    self::dispatch($this->id);
                    break;
                }
            }
        } finally {
            $before[0] ? $guard->setUser($before[0]) : $guard->forgetUser();
            app()->setLocale($before[1]);
        }
    }

    public function failed(?Throwable $e): void
    {
        ImportRun::whereKey($this->id)->update(['status' => 'failed']);
    }
}
