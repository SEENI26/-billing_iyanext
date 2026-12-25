<?php

namespace App\Modules\Subscription;

use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Parties\Models\Customer;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\Models\SubscriptionLimit;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

/** Keeps a business within its subscription. It only ever stops additions. */
class LimitGuard
{
    private const MB = 1024 * 1024;

    public function __construct(private TenantContext $context) {}

    /** Call inside the transaction that adds the record. */
    public function mustAllow(Limit $limit, int $adding = 1): void
    {
        $allowed = $this->allowed($limit);
        if ($allowed === null) {
            return;
        }
        if (DB::transactionLevel() === 0) {
            throw new LogicException('A limit must be checked in the transaction that adds the record.');
        }
        // One addition at a time, and a count that sees what the one before has just saved.
        Tenant::whereKey($this->context->id())->lockForUpdate()->first();

        if ($this->used($limit, lock: true) + $adding > $allowed) {
            throw $limit->reached($allowed);
        }
    }

    /** Call before keeping a file of this many bytes. */
    public function mustHaveSpace(int $bytes): void
    {
        $allowed = $this->allowed(Limit::Storage);
        if ($allowed !== null && $this->bytesUsed() + $bytes > $allowed * self::MB) {
            throw Limit::Storage->reached($allowed);
        }
    }

    /** @return array<string, array{used: int, limit: ?int}> */
    public function usage(): array
    {
        $usage = [];
        foreach (Limit::cases() as $limit) {
            $usage[$limit->value] = ['used' => $this->used($limit), 'limit' => $this->allowed($limit)];
        }

        return $usage;
    }

    private function allowed(Limit $limit): ?int
    {
        return SubscriptionLimit::where('key', $limit->value)->whereIn('subscription_id', Subscription::where('is_current', true)->select('id'))->value('value');
    }

    private function used(Limit $limit, bool $lock = false): int
    {
        $count = fn ($query) => $query->when($lock, fn ($q) => $q->sharedLock())->count();

        return match ($limit) {
            // Someone invited has a place, so that they are not turned away when they come.
            Limit::Users => $count(Membership::where('status', 'active')) + $count(Invitation::open()),
            Limit::Products => $count(Product::query()),
            Limit::Customers => $count(Customer::query()),
            Limit::Storage => (int) ceil($this->bytesUsed() / self::MB),
        };
    }

    private function bytesUsed(): int
    {
        $disk = Storage::disk('local');

        return array_sum(array_map($disk->size(...), $disk->allFiles("tenants/{$this->context->id()}")));
    }
}
