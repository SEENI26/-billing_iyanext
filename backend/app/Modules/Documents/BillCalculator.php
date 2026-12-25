<?php

namespace App\Modules\Documents;

use App\Support\Decimal;

/**
 * Works out a bill. packages/ui/src/totals.ts does the same while someone types;
 * both must give the figures in shared/bill-cases.json. Change one, change both.
 */
class BillCalculator
{
    private const TAXES = ['cgst', 'sgst', 'igst'];

    /**
     * @param  array{tax: string, inclusive: bool, round: bool, discount: ?array{type: string, value: string}, lines: list<array{quantity: string, rate: string, discount: ?array{type: string, value: string}, gst_rate: ?string}>}  $bill
     * @return array{lines: list<array<string, string>>, discount: string, taxable: string, cgst: string, sgst: string, igst: string, round_off: string, total: string, by_rate: list<array<string, ?string>>}
     */
    public static function work(array $bill): array
    {
        $tax = TaxMode::from($bill['tax']);
        $lines = $rates = $nets = [];

        foreach ($bill['lines'] as $i => $line) {
            $gross = Decimal::mul(self::read($line['quantity'], 3, "lines.$i.quantity"), self::read($line['rate'], 4, "lines.$i.rate"), 2);
            $discount = self::discount($line['discount'] ?? null, $gross, "lines.$i.discount");
            $rates[] = isset($line['gst_rate']) ? self::percent($line['gst_rate'], 2, "lines.$i.gst_rate") : null;
            $nets[] = Decimal::sub($gross, $discount, 2);
            $lines[] = ['gross' => $gross, 'discount' => $discount];
        }

        $shares = self::share(self::discount($bill['discount'] ?? null, self::sum($nets), 'discount'), $nets);
        foreach ($lines as $i => &$line) {
            // A line without a rate cannot be billed; until one is set it is shown without tax.
            $line += ['bill_discount' => $shares[$i]] + self::tax(Decimal::sub($nets[$i], $shares[$i], 2), $rates[$i] ?? '0', $tax, $bill['inclusive']);
        }
        unset($line);

        $exact = self::sum(array_column($lines, 'total'));
        $total = $bill['round'] ? Decimal::add(Decimal::round($exact, 0), '0', 2) : $exact;

        return [
            'lines' => $lines,
            'discount' => self::sum([...array_column($lines, 'discount'), ...$shares]),
            'taxable' => self::sum(array_column($lines, 'taxable')),
            ...array_combine(self::TAXES, array_map(fn ($t) => self::sum(array_column($lines, $t)), self::TAXES)),
            'round_off' => Decimal::sub($total, $exact, 2),
            'total' => $total,
            'by_rate' => $tax === TaxMode::None ? [] : self::byRate($lines, $rates),
        ];
    }

    /** CGST and SGST are each rounded, so they are always equal; IGST is rounded once. */
    private static function tax(string $value, string $rate, TaxMode $mode, bool $inclusive): array
    {
        $part = fn (int $parts) => Decimal::div(Decimal::mul($value, $rate, 4), Decimal::mul((string) $parts, $inclusive ? Decimal::add('100', $rate, 2) : '100', 2), 2);
        $half = $mode === TaxMode::SameState ? $part(2) : '0.00';
        $whole = $mode === TaxMode::OtherState ? $part(1) : '0.00';
        $taxes = self::sum([$half, $half, $whole]);
        $taxable = $inclusive ? Decimal::sub($value, $taxes, 2) : $value;

        return ['taxable' => $taxable, 'cgst' => $half, 'sgst' => $half, 'igst' => $whole, 'total' => Decimal::add($taxable, $taxes, 2)];
    }

    /**
     * Shares a discount by value, exactly: whole paise first, then one more paisa
     * each to the lines that lost most by it, earlier lines first.
     *
     * @param  list<string>  $nets
     * @return list<string>
     */
    private static function share(string $discount, array $nets): array
    {
        $all = self::paise(self::sum($nets));
        if ($all === '0') {
            return array_fill(0, count($nets), '0.00');
        }
        $give = self::paise($discount);
        $shares = $lost = [];
        foreach ($nets as $net) {
            $exact = bcmul($give, self::paise($net), 0);
            $shares[] = bcdiv($exact, $all, 0);
            $lost[] = bcmod($exact, $all, 0);
        }
        $left = (int) bcsub($give, array_reduce($shares, fn ($sum, $share) => bcadd($sum, $share, 0), '0'), 0);
        $order = array_keys($nets);
        usort($order, fn ($a, $b) => bccomp($lost[$b], $lost[$a], 0) ?: $a <=> $b);
        foreach (array_slice($order, 0, $left) as $i) {
            $shares[$i] = bcadd($shares[$i], '1', 0);
        }

        return array_map(fn ($share) => Decimal::div($share, '100', 2), $shares);
    }

    private static function byRate(array $lines, array $rates): array
    {
        $groups = [];
        foreach ($lines as $i => $line) {
            $group = $groups[$rates[$i] ?? ''] ??= ['gst_rate' => $rates[$i] === null ? null : Decimal::round($rates[$i], 2), 'taxable' => '0.00', 'cgst' => '0.00', 'sgst' => '0.00', 'igst' => '0.00'];
            foreach (['taxable', ...self::TAXES] as $key) {
                $group[$key] = Decimal::add($group[$key], $line[$key], 2);
            }
            $groups[$rates[$i] ?? ''] = $group;
        }
        // A rate nobody has set yet comes first.
        usort($groups, fn ($a, $b) => Decimal::cmp($a['gst_rate'] ?? '-1', $b['gst_rate'] ?? '-1'));

        return $groups;
    }

    private static function discount(?array $discount, string $of, string $field): string
    {
        if ($discount === null) {
            return '0.00';
        }
        if ($discount['type'] === 'percent') {
            return Decimal::div(Decimal::mul($of, self::percent($discount['value'], 4, $field), 6), '100', 2);
        }
        $amount = self::read($discount['value'], 2, $field);

        return $discount['type'] === 'amount' && Decimal::cmp($amount, $of) <= 0 ? $amount : throw new InvalidBill($field);
    }

    private static function percent(string $value, int $places, string $field): string
    {
        $value = self::read($value, $places, $field);

        return Decimal::cmp($value, '100') <= 0 ? $value : throw new InvalidBill($field);
    }

    /** A plain number, not below zero, with no more decimals than are kept. Extra zeros do no harm. */
    private static function read(string $value, int $places, string $field): string
    {
        if (! preg_match("/^\d+(\.\d{0,$places}0*)?$/D", $value) || str_ends_with($value, '.')) {
            throw new InvalidBill($field);
        }

        return Decimal::round($value, $places);
    }

    private static function sum(array $amounts): string
    {
        return array_reduce($amounts, fn ($sum, $amount) => Decimal::add($sum, $amount, 2), '0.00');
    }

    private static function paise(string $amount): string
    {
        return bcmul($amount, '100', 0);
    }
}
