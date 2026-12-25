<?php

namespace App\Support;

use RuntimeException;

/** A refusal the person can act on, with a stable code for the frontend. */
class ApiProblem extends RuntimeException
{
    public function __construct(public readonly string $problemCode, string $message, public readonly int $status = 422, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
