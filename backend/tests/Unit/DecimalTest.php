<?php

use App\Support\Decimal;

it('rounds half away from zero, without floats', function () {
    expect(Decimal::round('1.005', 2))->toBe('1.01')->and(Decimal::round('-1.005', 2))->toBe('-1.01')
        ->and(Decimal::round('2', 3))->toBe('2.000')->and(Decimal::round('-0.001', 2))->toBe('0.00');
});

it('adds, takes away, multiplies and divides to a chosen number of places', function () {
    expect(Decimal::mul('3', '0.1', 2))->toBe('0.30')->and(Decimal::div('10', '3', 6))->toBe('3.333333')
        ->and(Decimal::div('2', '3', 2))->toBe('0.67')->and(Decimal::add('0.1', '0.2', 1))->toBe('0.3')
        ->and(Decimal::sub('1', '1.005', 2))->toBe('-0.01')->and(Decimal::mul('1.005', '1', 2))->toBe('1.01');
});

it('compares by value, not by how it is written', function () {
    expect(Decimal::cmp('1.0', '1'))->toBe(0)->and(Decimal::cmp('-2', '1'))->toBe(-1)->and(Decimal::cmp('10', '9.999'))->toBe(1);
});
