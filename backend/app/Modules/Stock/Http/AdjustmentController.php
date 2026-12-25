<?php

namespace App\Modules\Stock\Http;

use App\Modules\Catalog\Models\Product;
use App\Modules\Stock\AdjustmentService;
use App\Modules\Stock\Models\StockAdjustment;
use App\Modules\Stock\Models\StockAdjustmentLine;
use App\Modules\Tenancy\TenantContext;
use App\Support\Listing;
use App\Support\Today;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdjustmentController
{
    private const WITH = ['lines.product.unitRow', 'creator', 'decider'];

    public function __construct(private AdjustmentService $adjustments) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(['waiting', 'applied', 'rejected'])]])['status'] ?? null;

        return Listing::respond(StockAdjustment::with(self::WITH)->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(Listing::PER_PAGE), $this->payload(...));
    }

    public function store(Request $request, TenantContext $context): JsonResponse
    {
        $count = $request->input('reason') === 'count';
        $way = AdjustmentService::REASONS[is_string($request->input('reason')) ? $request->input('reason') : ''] ?? 0;
        $data = $request->validate([
            'client_key' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(array_keys(AdjustmentService::REASONS))],
            'note' => ['nullable', 'required_if:reason,other', 'string', 'max:500'],
            'adjusted_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Today::date()],
            'lines' => ['required', 'array', 'list', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $context->id())],
            'lines.*.change' => $count ? ['exclude'] : ['required', 'numeric', 'decimal:0,3', 'not_in:0', match ($way) {
                -1 => 'between:-9999999999,-0.001', 1 => 'between:0.001,9999999999', default => 'between:-9999999999,9999999999',
            }],
            'lines.*.counted' => $count ? ['required', 'numeric', 'decimal:0,3', 'between:0,9999999999'] : ['exclude'],
        ], ['lines.*.change.between' => __($way < 0 ? 'This reason only takes stock out.' : 'This reason only adds stock.'), 'lines.*.change.not_in' => __('Enter a quantity other than zero.')]);

        $services = Product::whereIn('id', array_column($data['lines'], 'product_id'))->where('is_service', true)->pluck('id')->all();
        foreach ($data['lines'] as $i => $line) {
            if (in_array((int) $line['product_id'], $services, true)) {
                throw ValidationException::withMessages(["lines.$i.product_id" => __('This is a service, so it has no stock.')]);
            }
        }
        $data['adjusted_on'] ??= Today::date();
        $adjustment = $this->adjustments->create($data, $request->user());

        return $this->respond($adjustment, $adjustment->wasRecentlyCreated ? 201 : 200);
    }

    public function approve(Request $request, int $adjustment): JsonResponse
    {
        return $this->respond($this->adjustments->approve($adjustment, $request->user()));
    }

    public function reject(Request $request, int $adjustment): JsonResponse
    {
        StockAdjustment::findOrFail($adjustment);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        return $this->respond($this->adjustments->reject($adjustment, $note, $request->user()));
    }

    private function respond(StockAdjustment $adjustment, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->payload($adjustment->fresh(self::WITH))], $status);
    }

    private function payload(StockAdjustment $a): array
    {
        return $a->only(['id', 'reason', 'note', 'status', 'decision_note']) + [
            'adjusted_on' => $a->adjusted_on->toDateString(), 'created_at' => $a->created_at->toIso8601String(), 'decided_at' => $a->decided_at?->toIso8601String(),
            'created_by' => $a->creator?->name, 'decided_by' => $a->decider?->name,
            'lines' => $a->lines->map(fn (StockAdjustmentLine $l) => ['product_id' => $l->product_id, 'name' => $l->product->name, 'unit' => $l->product->unit, 'change' => $l->change, 'counted' => $l->counted, 'system_quantity' => $l->system_quantity])->all(),
        ];
    }
}
