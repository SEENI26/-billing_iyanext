<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** One error shape for the whole API: { message, code, errors }. */
class ApiExceptionRenderer
{
    private const CODES = [
        400 => ['bad_request', 'The request could not be understood.'],
        401 => ['unauthenticated', 'Please sign in.'],
        403 => ['forbidden', 'You do not have permission to do this.'],
        404 => ['not_found', 'Not found.'],
        405 => ['method_not_allowed', 'This action is not supported here.'],
        413 => ['too_large', 'The upload is too large.'],
        419 => ['session_expired', 'Your session has expired. Please refresh and try again.'],
        429 => ['too_many_attempts', 'Too many attempts. Please wait and try again.'],
        503 => ['maintenance', 'The service is briefly unavailable.'],
    ];

    public static function render(Throwable $e): JsonResponse
    {
        if ($e instanceof ApiProblem) {
            return self::json($e->getMessage(), $e->problemCode, $e->status, $e->errors);
        }
        if ($e instanceof ValidationException) {
            return self::json($e->getMessage(), 'validation_failed', $e->status, $e->errors());
        }

        $status = match (true) {
            $e instanceof AuthenticationException => 401,
            $e instanceof ModelNotFoundException => 404,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
        [$code, $message] = self::CODES[$status] ?? ['server_error', 'Something went wrong. Please try again.'];
        $message = __($message);
        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        if ($status === 500 && config('app.debug')) {
            $message = $e::class.': '.$e->getMessage();
        }

        return self::json($message, $code, $status, [], $headers);
    }

    private static function json(string $message, string $code, int $status, array $errors = [], array $headers = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, 'code' => $code, 'errors' => (object) $errors], $status, $headers);
    }
}
