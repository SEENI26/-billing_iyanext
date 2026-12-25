<?php

namespace App\Modules\Stock\Http;

use App\Modules\Access\PermissionChecker;
use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Stock\AdjustmentService;
use App\Modules\Stock\Models\StockAdjustment;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\StockLevel;
use App\Modules\Stock\StockService;
use App\Support\Decimal;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockController
{
    public function __construct(private StockService $stock, private PermissionChecker $permissions) {}

    /** What there is of everything that is stocked and still sold. */
    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'status' => ['nullable', Rule::in(StockLevel::FILTERS)]]);
        $costs = $this->seesCosts($request);
        $base = Product::query()->where('products.is_active', true)->where('products.is_service', false)
            ->join('stock_balances', fn ($join) => $join->on('stock_balances.product_id', '=', 'products.id')->on('stock_balances.tenant_id', '=', 'products.tenant_id')->where('stock_balances.location_id', $this->stock->locationId()));

        // Every product counts towards the total, whatever the list is showing.
        $total = $costs ? ['total_value' => Decimal::round((string) (clone $base)->selectRaw('coalesce(sum(round(greatest(stock_balances.quantity, 0) * stock_balances.average_cost, 2)), 0) as total')->value('total'), 2)] : [];

        $list = Listing::matching($base, $filter['q'] ?? null, 'products.search_text');
        if (isset($filter['status'])) {
            StockLevel::filter($list, $filter['status']);
        }
        $page = $list->with('unitRow')->select('products.*', 'stock_balances.quantity', 'stock_balances.average_cost')->orderBy('products.name')->orderBy('products.id')->paginate(Listing::PER_PAGE);

        return Listing::respond($page, fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'code' => $p->code, 'unit' => $p->unit, 'min_stock' => $p->min_stock, 'max_stock' => $p->max_stock, 'quantity' => $p->quantity, 'status' => StockLevel::status($p, $p->quantity)]
            + ($costs ? ['average_cost' => $p->average_cost, 'value' => StockLevel::value($p->quantity, $p->average_cost)] : []), $total);
    }

    /** Why the stock of one product is what it is, newest first. */
    public function movements(Request $request, Product $product): JsonResponse
    {
        $page = StockMovement::where('product_id', $product->id)->latest('id')->paginate(Listing::PER_PAGE);
        $rows = collect($page->items());
        $people = User::whereIn('id', $rows->pluck('user_id')->filter())->pluck('name', 'id');
        $adjustments = StockAdjustment::whereIn('id', $rows->where('source_type', AdjustmentService::SOURCE)->pluck('source_id'))->get()->keyBy('id');
        $costs = $this->seesCosts($request);

        return Listing::respond($page, function (StockMovement $m) use ($people, $adjustments, $costs) {
            $adjustment = $m->source_type === AdjustmentService::SOURCE ? $adjustments[$m->source_id] ?? null : null;

            return ['id' => $m->id, 'kind' => $m->kind->value, 'quantity' => $m->quantity, 'balance_after' => $m->balance_after, 'reason' => $adjustment?->reason, 'note' => $adjustment?->note,
                'user' => $people[$m->user_id] ?? null, 'happened_on' => $m->happened_on->toDateString(), 'created_at' => $m->created_at->toIso8601String()]
                + ($costs ? ['unit_cost' => $m->unit_cost] : []);
        });
    }

    public function settings(): JsonResponse
    {
        return new JsonResponse(['data' => ['allow_negative' => $this->stock->allowsNegative()]]);
    }

    public function updateSettings(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = ['allow_negative' => (bool) $request->validate(['allow_negative' => ['required', 'boolean']])['allow_negative']];
        $before = ['allow_negative' => $this->stock->allowsNegative()];
        TenantSetting::updateOrCreate(['group' => 'stock'], ['value' => $data]);
        if ($data !== $before) {
            $audit->record('settings.stock_updated', null, $before, $data);
        }

        return $this->settings();
    }

    private function seesCosts(Request $request): bool
    {
        return $this->permissions->allows($request->user(), 'products.see_purchase_price');
    }
}
