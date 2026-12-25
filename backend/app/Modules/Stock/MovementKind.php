<?php

namespace App\Modules\Stock;

/** Why stock changed. Selling and buying add their own kinds. */
enum MovementKind: string
{
    case Opening = 'opening';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
}
