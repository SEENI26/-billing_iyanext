<?php

use App\Modules\Stock\StockMath;

it('works out quantity and weighted average cost', function (array $in, array $out) {
    expect(StockMath::apply(...$in))->toBe($out);
})->with([
    'in, above zero' => [['10', '100', '10', '120'], ['20.000', '110.000000']],
    'out, at the average' => [['20', '110', '-5', null], ['15.000', '110.000000']],
    'in, from below zero' => [['-3', '50', '10', '60'], ['7.000', '60.000000']],
    'out, taking back a purchase' => [['20', '110', '-10', '120'], ['10.000', '100.000000']],
    'out, to nothing' => [['5', '10', '-5', '10'], ['0.000', '10.000000']],
    'in, cost not known' => [['4', '25', '2', null], ['6.000', '25.000000']],
    'out, would make a negative cost' => [['10', '10', '-5', '30'], ['5.000', '10.000000']],
    'thirds' => [['1', '10', '2', '20'], ['3.000', '16.666667']],
    'loose goods' => [['0', '0', '12.5', '40'], ['12.500', '40.000000']],
]);
