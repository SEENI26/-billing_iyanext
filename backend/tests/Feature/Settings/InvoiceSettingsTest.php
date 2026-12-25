<?php

use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Parties\Models\Customer;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = tenantOf($this->owner);
    $this->actingAs($this->owner);
    $this->series = fn (array $of) => $this->putJson('/api/v1/settings/invoice', ['series' => array_map(fn ($s) => $s + ['next_number' => 1, 'digits' => 4, 'reset_yearly' => true], $of)]);
});

it('knows which union territories charge UTGST instead of SGST', function () {
    expect(State::where('uses_utgst', true)->orderBy('gst_code')->pluck('gst_code')->all())->toBe(['04', '26', '31', '35', '38']);
    // These have a legislature of their own, so they charge SGST.
    expect(State::whereIn('gst_code', ['01', '07', '34'])->where('is_union_territory', true)->count())->toBe(3);
});

it('refuses a number format that could pass 16 characters', function () {
    ($this->series)(['tax_invoice' => ['prefix' => 'INV/']])->assertOk();
    ($this->series)(['tax_invoice' => ['prefix' => 'INVOICE/']])->assertUnprocessable()->assertJsonValidationErrors(['series.tax_invoice.prefix' => '16']);
    ($this->series)(['tax_invoice' => ['prefix' => 'INVOICE/', 'reset_yearly' => false]])->assertOk();
    // The starting number is longer than the digits chosen.
    ($this->series)(['tax_invoice' => ['prefix' => 'INV/', 'next_number' => 12345678]])->assertUnprocessable()->assertJsonValidationErrors('series.tax_invoice.prefix');
});

it('counts a shorter year when the financial year is the calendar year', function () {
    ($this->series)(['tax_invoice' => ['prefix' => 'BILLS/']])->assertOk();
    ($this->series)(['tax_invoice' => ['prefix' => 'BILLS//']])->assertUnprocessable();
    $this->tenant->update(['financial_year_start_month' => 1]);
    $this->actingAs($this->owner->fresh());
    ($this->series)(['tax_invoice' => ['prefix' => 'BILLS//']])->assertOk();
});

it('refuses two documents with the same prefix, also one saved earlier', function () {
    ($this->series)(['quotation' => ['prefix' => 'A/'], 'proforma' => ['prefix' => 'a/']])->assertUnprocessable()->assertJsonValidationErrors(['series.proforma.prefix' => 'Quotation']);
    ($this->series)(['quotation' => ['prefix' => 'INV/']])->assertUnprocessable()->assertJsonValidationErrors('series.quotation.prefix');
    ($this->series)(['quotation' => ['prefix' => 'QTN/']])->assertOk();
});

it('checks the UPI id, the discount limit and the paper', function () {
    $put = fn (array $data) => $this->putJson('/api/v1/settings/invoice', $data);
    $put(['upi_id' => 'shop@okaxis', 'discount_limit' => 12.5, 'round_total' => false, 'paper' => 'a5'])->assertOk()
        ->assertJsonPath('data.upi_id', 'shop@okaxis')->assertJsonPath('data.discount_limit', '12.5')->assertJsonPath('data.round_total', false)->assertJsonPath('data.paper', 'a5');
    $put(['upi_id' => ''])->assertOk();
    foreach ([['upi_id' => 'shop'], ['upi_id' => 'shop@okaxis&am=1'], ['discount_limit' => 101], ['discount_limit' => -1], ['discount_limit' => null], ['paper' => 'a3']] as $bad) {
        $put($bad)->assertUnprocessable()->assertJsonValidationErrors(array_key_first($bad));
    }
});

it('starts a business with rounding on and a discount limit of 10 percent', function () {
    $this->getJson('/api/v1/settings/invoice')->assertJsonPath('data.round_total', true)->assertJsonPath('data.discount_limit', '10')->assertJsonPath('data.upi_id', '');
});

it('does not accept a first prefix at sign-up that the settings would refuse', function () {
    $register = fn (array $data) => $this->postJson('/api/v1/register', registration($data));
    $register(['invoice_prefix' => 'INVOICE/'])->assertUnprocessable()->assertJsonValidationErrors('invoice_prefix');
    $register(['invoice_prefix' => 'QT/'])->assertUnprocessable()->assertJsonValidationErrors('invoice_prefix');
    $register(['invoice_prefix' => 'INVOICE/', 'reset_numbers_yearly' => false])->assertCreated();
});

it('gives a business from before these settings their starting values and keeps its own', function () {
    asTenant($this->tenant, function () {
        $setting = TenantSetting::where('group', 'invoice')->sole();
        $old = ['terms' => null, 'paper' => 'thermal_80', 'columns' => ['default' => ['product', 'amount']], 'series' => ['tax_invoice' => ['prefix' => 'OLD-', 'next_number' => 77, 'digits' => 3, 'reset_yearly' => false]]];
        $setting->update(['value' => $old]);
        (require database_path('migrations/2026_12_28_000002_add_new_invoice_settings.php'))->up();
        expect($setting->fresh()->value)->toEqual($old + ['upi_id' => '', 'round_total' => true, 'discount_limit' => '10']);

        // Running it again changes nothing that was chosen since.
        $setting->update(['value' => ['discount_limit' => '5'] + $setting->fresh()->value]);
        (require database_path('migrations/2026_12_28_000002_add_new_invoice_settings.php'))->up();
        expect($setting->fresh()->value['discount_limit'])->toBe('5');
    });
});

it('has a credit limit only with Customer Credit on, and keeps it while the module is off', function () {
    $id = $this->postJson('/api/v1/customers', ['name' => 'Kumar', 'credit_limit' => 5000])->assertCreated()->assertJsonPath('data.values.credit_limit', '5000.00')->json('data.id');
    $this->postJson('/api/v1/customers', ['name' => 'X', 'credit_limit' => '10.123'])->assertUnprocessable()->assertJsonValidationErrors('credit_limit');

    $this->putJson('/api/v1/settings/modules/customer_credit', ['enabled' => false])->assertNoContent();
    expect(array_column($this->getJson('/api/v1/tenant/config')->json('data.fields.customer'), 'key'))->not->toContain('credit_limit');
    $this->putJson("/api/v1/customers/$id", ['name' => 'Kumar S', 'credit_limit' => 1])->assertOk()->assertJsonMissingPath('data.values.credit_limit');
    asTenant($this->tenant, fn () => expect(Customer::find($id)->credit_limit)->toBe('5000.00'));

    $this->putJson('/api/v1/settings/modules/customer_credit', ['enabled' => true])->assertNoContent();
    $this->getJson("/api/v1/customers/$id")->assertJsonPath('data.values.credit_limit', '5000.00');
});

it('lets managers, not cashiers, approve sales over the credit limit', function () {
    $may = fn (string $role) => $this->switchTo(staffMember($this->owner, $role))->getJson('/api/v1/tenant/config')->json('data.permissions');
    expect($may('manager'))->toContain('sales.approve_credit')->and($may('cashier'))->not->toContain('sales.approve_credit');
});
