<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception on api/* as { "error": { code, message, details } }.
 */
class ApiErrorRenderer
{
    public function render(Throwable $e): JsonResponse
    {
        $error = match (true) {
            $e instanceof ApiException => $e,
            $e instanceof ValidationException => new ApiException(ErrorCode::ValidationFailed, ['fields' => $e->errors()]),
            $e instanceof AuthenticationException => new ApiException(ErrorCode::Unauthenticated),
            $e instanceof HttpExceptionInterface => new ApiException(ErrorCode::fromStatus($e->getStatusCode())),
            default => new ApiException(ErrorCode::ServerError),
        };

        return new JsonResponse(
            ['error' => $error->toArray()],
            $e instanceof HttpExceptionInterface ? $e->getStatusCode() : $error->getStatusCode(),
            $e instanceof HttpExceptionInterface ? $e->getHeaders() : [],
        );
    }
}
