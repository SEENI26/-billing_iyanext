<?php

namespace App\Support;

use Closure;
use Illuminate\Database\QueryException;

/** Turns MySQL's refusal to delete a record others point at into something a person can act on. */
class InUse
{
    private const ROW_IS_REFERENCED = 1451;

    public static function check(Closure $delete, string $message): void
    {
        try {
            $delete();
        } catch (QueryException $e) {
            throw ($e->errorInfo[1] ?? null) === self::ROW_IS_REFERENCED ? new ApiProblem('in_use', $message, 409) : $e;
        }
    }
}
