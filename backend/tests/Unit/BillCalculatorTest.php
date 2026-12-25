<?php

use App\Modules\Documents\BillCalculator;
use App\Modules\Documents\InvalidBill;
use App\Modules\Documents\TaxMode;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

function billCases(string $part): array
{
    $cases = json_decode(file_get_contents(__DIR__.'/../../../shared/bill-cases.json'), true, flags: JSON_THROW_ON_ERROR)[$part];

    return array_combine(array_column($cases, 'name'), array_map(fn ($c) => [$c['bill'], $c['figures'] ?? null], $cases));
}

/** Bills nobody chose, the same ones at every run. */
function randomBills(int $count): Generator
{
    $dice = new Randomizer(new Mt19937(2627));
    $number = fn (int $whole, int $places) => $dice->getInt(0, $whole).'.'.str_pad((string) $dice->getInt(0, 10 ** $places - 1), $places, '0', STR_PAD_LEFT);
    $percent = fn () => $dice->getInt(0, 2) ? null : ['type' => 'percent', 'value' => $number(99, 2)];

    for ($i = 0; $i < $count; $i++) {
        $lines = [];
        for ($n = $dice->getInt(1, 12); $n > 0; $n--) {
            $lines[] = ['quantity' => $number(50, 3), 'rate' => $number(5000, 4), 'discount' => $percent(), 'gst_rate' => ['0', '0.25', '3', '5', '12', '18', '28', '40'][$dice->getInt(0, 7)]];
        }
        yield ['tax' => ['same_state', 'other_state'][$dice->getInt(0, 1)], 'inclusive' => (bool) $dice->getInt(0, 1), 'round' => (bool) $dice->getInt(0, 1), 'discount' => $percent(), 'lines' => $lines];
    }
}

$sum = fn (array $rows, string $key) => array_reduce($rows, fn ($total, $row) => Decimal::add($total, $row[$key], 2), '0.00');

it('gives the agreed figures', function (array $bill, array $figures) {
    expect(BillCalculator::work($bill))->toBe($figures);
})->with(billCases('cases'));

it('refuses a bill that cannot be worked out', function (array $bill) {
    BillCalculator::work($bill);
})->with(billCases('refused'))->throws(InvalidBill::class);

it('says which line is wrong', function () {
    $line = ['quantity' => '1', 'rate' => '10', 'discount' => null, 'gst_rate' => '5'];
    $bill = ['tax' => 'same_state', 'inclusive' => false, 'round' => true, 'discount' => null, 'lines' => [$line, ['rate' => '-1'] + $line]];

    expect(fn () => BillCalculator::work($bill))->toThrow(fn (InvalidBill $e) => expect($e->field)->toBe('lines.1.rate'));
});

it('always adds up', function () use ($sum) {
    foreach (randomBills(500) as $bill) {
        $f = BillCalculator::work($bill);
        $net = Decimal::sub($sum($f['lines'], 'gross'), $sum($f['lines'], 'discount'), 2);
        $values = Decimal::sub($net, $sum($f['lines'], 'bill_discount'), 2);
        $billDiscount = $bill['discount'] ? Decimal::div(Decimal::mul($net, $bill['discount']['value'], 6), '100', 2) : '0.00';
        $before = Decimal::sub($f['total'], $f['round_off'], 2);

        expect($f['cgst'])->toBe($f['sgst'])
            ->and($sum($f['lines'], 'bill_discount'))->toBe($billDiscount)
            ->and($sum($f['lines'], 'total'))->toBe($before)
            ->and($bill['inclusive'] ? $before : $f['taxable'])->toBe($values);
        foreach (['taxable', 'cgst', 'sgst', 'igst'] as $key) {
            expect($sum($f['by_rate'], $key))->toBe($f[$key]);
        }
        foreach ($f['lines'] as $line) {
            expect($line['cgst'])->toBe($line['sgst'])->and(Decimal::cmp($line['taxable'], '0'))->toBeGreaterThanOrEqual(0);
        }
    }
});

it('chooses the tax by where the goods go and who is selling', function (string $status, string $place, TaxMode $mode) {
    DB::table('states')->insertOrIgnore(['id' => 29, 'gst_code' => '29', 'name' => 'Karnataka', 'name_ta' => 'கர்நாடகா']);
    expect(TaxMode::for(makeTenant(['gst_status' => $status]), $place))->toBe($mode);
})->with([
    'registered, own state' => ['registered', '33', TaxMode::SameState],
    'registered, other state' => ['registered', '29', TaxMode::OtherState],
    'composition' => ['composition', '29', TaxMode::None],
    'unregistered' => ['unregistered', '33', TaxMode::None],
]);
