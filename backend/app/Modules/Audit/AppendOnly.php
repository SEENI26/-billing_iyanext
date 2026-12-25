<?php

namespace App\Modules\Audit;

use LogicException;

trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        $refuse = fn () => throw new LogicException('This record is history: it cannot be changed or removed.');
        static::updating($refuse);
        static::deleting($refuse);
    }
}
