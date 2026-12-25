<?php

namespace App\Modules\Documents;

use InvalidArgumentException;

/** A bill whose figures cannot be worked out, and the part that is wrong. */
class InvalidBill extends InvalidArgumentException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct("The bill cannot be worked out: $field.");
    }
}
