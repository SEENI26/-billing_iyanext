<?php

use App\Modules\Identity\Support\Gstin;
use App\Modules\Identity\Support\IndianMobile;

it('accepts a mobile however it is typed', fn (string $raw) => expect(IndianMobile::normalise($raw))->toBe('9876543210'))
    ->with(['+91 98765 43210', '098765 43210', '9876543210', '91-9876543210', '00919876543210', ' (+91) 98765.43210 ']);

it('refuses what is not an Indian mobile', fn (string $raw) => expect(IndianMobile::normalise($raw))->toBeNull())
    ->with(['1234567890', '98765', '98765432101', 'abc9876543210', '']);

it('keeps a ten-digit number that starts with 91', fn () => expect(IndianMobile::normalise('9198765432'))->toBe('9198765432'));

it('checks a GSTIN', function (string $gstin, bool $valid) {
    expect(Gstin::isValid($gstin))->toBe($valid);
})->with([['27AAPFU0939F1ZV', true], ['27aapfu0939f1zv', true], ['27AAPFU0939F1ZA', false], ['27AAPFU0939F1Z', false], ['', false]]);

it('reads the state from a GSTIN', fn () => expect(Gstin::stateCode('27AAPFU0939F1ZV'))->toBe('27'));
