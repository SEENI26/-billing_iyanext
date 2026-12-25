<?php

use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\MovementKind;
use App\Modules\Stock\StockService;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->product = fn (array $v = []) => $this->postJson('/api/v1/products', $v + ['name' => 'Rice', 'unit' => 'Kg', 'selling_price' => '60', 'opening_stock' => '10', 'purchase_price' => '40'])->assertCreated()->json('data.id');
    $this->adjust = fn (string $reason, array $lines, array $more = []) => $this->postJson('/api/v1/stock/adjustments', $more + ['client_key' => (string) Str::uuid(), 'reason' => $reason, 'lines' => $lines]);
    $this->quantity = fn (int $id) => asTenant($this->tenant, fn () => app(StockService::class)->levels([$id])[$id]['quantity']);
});

it('applies at once for someone who may approve', function () {
    $id = ($this->product)();
    ($this->adjust)('damaged', [['product_id' => $id, 'change' => '-2.5']], ['note' => 'Rain'])->assertCreated()->assertJsonPath('data.status', 'applied')->assertJsonPath('data.decided_by', 'Kavitha')
        ->assertJsonPath('data.lines.0', ['product_id' => $id, 'name' => 'Rice', 'unit' => 'Kg', 'change' => '-2.500', 'counted' => null, 'system_quantity' => '10.000']);
    expect(($this->quantity)($id))->toBe('7.500');
    expect($this->getJson("/api/v1/stock/$id/movements")->json('data.0'))->toMatchArray(['kind' => 'adjustment', 'reason' => 'damaged', 'note' => 'Rain', 'quantity' => '-2.500']);
});

it('checks that the direction suits the reason', function (string $reason, string $change, bool $ok) {
    ($this->adjust)($reason, [['product_id' => ($this->product)(), 'change' => $change]], ['note' => 'x'])->assertStatus($ok ? 201 : 422);
})->with([
    ['damaged', '1', false], ['lost', '1', false], ['own_use', '1', false], ['found', '-1', false], ['other', '0', false], ['found', '1.2345', false],
    ['lost', '-1', true], ['own_use', '-1', true], ['found', '1', true], ['other', '-1', true], ['other', '1', true],
]);

it('refuses what makes no sense', function () {
    $id = ($this->product)();
    $service = ($this->product)(['name' => 'Delivery', 'is_service' => true, 'opening_stock' => null]);
    ($this->adjust)('found', [])->assertStatus(422);
    ($this->adjust)('found', [['product_id' => $service, 'change' => '1']])->assertStatus(422)->assertJsonValidationErrors('lines.0.product_id');
    ($this->adjust)('found', [['product_id' => $id, 'change' => '1'], ['product_id' => $id, 'change' => '1']])->assertStatus(422);
    ($this->adjust)('other', [['product_id' => $id, 'change' => '1']])->assertStatus(422)->assertJsonValidationErrors('note');
    ($this->adjust)('count', [['product_id' => $id, 'change' => '1']])->assertStatus(422)->assertJsonValidationErrors('lines.0.counted');
    ($this->adjust)('found', [['product_id' => $id, 'change' => '1']], ['adjusted_on' => now()->addDays(3)->toDateString()])->assertStatus(422);
    expect(($this->quantity)($id))->toBe('10.000');
});

it('turns a count into a difference, and applies that difference later', function () {
    $id = ($this->product)();
    $this->switchTo(staffMember($this->owner, ['stock.view', 'stock.create', 'products.view']));
    $a = ($this->adjust)('count', [['product_id' => $id, 'counted' => '7']])->assertCreated()->assertJsonPath('data.status', 'waiting')
        ->assertJsonPath('data.lines.0.change', '-3.000')->assertJsonPath('data.lines.0.counted', '7.000')->json('data.id');
    // Two are sold while the count waits.
    asTenant($this->tenant, fn () => DB::transaction(fn () => app(StockService::class)->move(MovementKind::Adjustment, 'test', 1, [['product_id' => $id, 'quantity' => '-2']], '2026-12-26')));
    $this->switchTo($this->owner);
    $this->postJson("/api/v1/stock/adjustments/$a/approve")->assertOk();
    expect(($this->quantity)($id))->toBe('5.000');
});

it('waits for approval, and moves stock once', function () {
    $id = ($this->product)();
    $this->switchTo($helper = staffMember($this->owner, ['stock.view', 'stock.create', 'products.view']));
    $a = ($this->adjust)('lost', [['product_id' => $id, 'change' => '-1']])->assertJsonPath('data.status', 'waiting')->json('data.id');
    $b = ($this->adjust)('lost', [['product_id' => $id, 'change' => '-4']])->json('data.id');
    expect(($this->quantity)($id))->toBe('10.000');
    $this->postJson("/api/v1/stock/adjustments/$a/approve")->assertForbidden();
    $this->postJson("/api/v1/stock/adjustments/$a/reject", ['note' => 'No'])->assertForbidden();

    $this->switchTo($this->owner);
    expect($this->getJson('/api/v1/stock/adjustments?status=waiting')->json('meta.total'))->toBe(2);
    $this->postJson("/api/v1/stock/adjustments/$a/approve")->assertOk()->assertJsonPath('data.status', 'applied');
    $this->postJson("/api/v1/stock/adjustments/$a/approve")->assertStatus(409)->assertJsonPath('code', 'already_decided');
    $this->postJson("/api/v1/stock/adjustments/$b/reject")->assertStatus(422)->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/stock/adjustments/$b/reject", ['note' => 'Counted again, all here'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.decision_note', 'Counted again, all here');
    $this->postJson("/api/v1/stock/adjustments/$b/approve")->assertStatus(409);
    expect(($this->quantity)($id))->toBe('9.000');
    expect(collect($this->getJson('/api/v1/activity')->json('data'))->pluck('action')->all())->toContain('stock.adjustment_created', 'stock.adjustment_approved', 'stock.adjustment_rejected');
});

it('saves once when Save is pressed twice', function () {
    $id = ($this->product)();
    $key = ['client_key' => (string) Str::uuid()];
    $first = ($this->adjust)('lost', [['product_id' => $id, 'change' => '-1']], $key)->assertCreated()->json('data');
    $second = ($this->adjust)('lost', [['product_id' => $id, 'change' => '-1']], $key)->assertOk()->json('data');
    expect($second)->toBe($first)->and(($this->quantity)($id))->toBe('9.000');
    ($this->adjust)('lost', [['product_id' => $id, 'change' => '-1']], ['client_key' => 'x'])->assertStatus(422);
});

it('goes below zero only if the business allows it', function () {
    $id = ($this->product)();
    $this->getJson('/api/v1/settings/stock')->assertOk()->assertJsonPath('data.allow_negative', true);
    $this->putJson('/api/v1/settings/stock', ['allow_negative' => false])->assertOk();
    $reply = ($this->adjust)('lost', [['product_id' => $id, 'change' => '-11']])->assertStatus(422)->assertJsonPath('code', 'not_enough_stock');
    expect($reply->json('message'))->toContain('Rice')->toContain('10')->and($this->getJson('/api/v1/stock/adjustments')->json('meta.total'))->toBe(0);
    $this->putJson('/api/v1/settings/stock', ['allow_negative' => true]);
    ($this->adjust)('lost', [['product_id' => $id, 'change' => '-11']])->assertCreated();
    expect(($this->quantity)($id))->toBe('-1.000');
});

it('values found goods at the purchase price when they have no cost yet', function () {
    $id = ($this->product)(['opening_stock' => null]);
    ($this->adjust)('found', [['product_id' => $id, 'change' => '2']])->assertCreated();
    expect(asTenant($this->tenant, fn () => StockMovement::sole()->unit_cost))->toBe('40.000000');
});

it('shows no cost in adjustments', function () {
    ($this->adjust)('found', [['product_id' => ($this->product)(), 'change' => '1']]);
    expect($this->getJson('/api/v1/stock/adjustments')->assertOk()->getContent())->not->toContain('cost');
});
