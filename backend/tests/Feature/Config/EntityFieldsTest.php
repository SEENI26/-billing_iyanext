<?php

use App\Modules\Access\Models\Role;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('ice_cream');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->in = fn (Closure $do) => asTenant($this->tenant, $do);
});

it('hides a field from a person without its permission', function () {
    $cashier = makeUser($this->tenant);
    ($this->in)(function () use ($cashier) {
        $cashier->roles()->attach(Role::where('key', 'cashier')->value('id'));
        $keys = fn ($user) => array_column(app(EntityFields::class)->for('product', $user), 'key');
        expect($keys($this->owner))->toContain('purchase_price')->and($keys($cashier->fresh()))->toContain('selling_price')->not->toContain('purchase_price');
    });
});

it('separates columns from the industry\'s own values, and reads them back together', function () {
    ($this->in)(function () {
        $service = app(EntityFields::class);
        $fields = $service->for('product', $this->owner);
        $split = $service->split($fields, ['code' => 'V1', 'flavour' => 'Vanilla', 'unknown' => 'x']);
        expect($split)->toBe(['columns' => ['code' => 'V1'], 'attributes' => ['flavour' => 'Vanilla']]);

        $model = new class extends Model
        {
            protected $guarded = [];

            protected $casts = ['attributes' => 'array'];
        };
        $model->forceFill(['code' => 'V1', 'name' => 'VANILLA Cup', 'attributes' => ['flavour' => 'வெண்ணிலா', 'gone' => 'kept, not shown']]);
        $values = $service->values($fields, $model);
        expect($values)->toMatchArray(['code' => 'V1', 'flavour' => 'வெண்ணிலா', 'serving_size' => null])->not->toHaveKey('gone');
        expect($service->searchText('product', $model))->toBe('vanilla cup v1 வெண்ணிலா');
    });
});

it('offers every state, by GST code, on customers and suppliers', function () {
    ($this->in)(function () {
        foreach (['customer', 'supplier'] as $entity) {
            $state = collect(app(EntityFields::class)->for($entity, $this->owner))->firstWhere('key', 'state_code');
            expect($state['options'])->toHaveCount(State::count())->and($state['options'])->toContainEqual(['value' => '33', 'label' => 'Tamil Nadu', 'label_ta' => 'தமிழ்நாடு']);
            expect(array_filter(array_column($state['options'], 'value'), fn ($v) => ! is_string($v)))->toBe([]);
        }
    });
});

it('does not tell the screens about a field that does nothing yet', function () {
    $this->actingAs(registerBusiness('grocery'));
    expect(array_column($this->getJson('/api/v1/tenant/config')->json('data.fields.customer'), 'key'))->toContain('mobile')->not->toContain('credit_limit');
});
