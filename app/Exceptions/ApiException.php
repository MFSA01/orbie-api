<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An expected failure with a stable error code. Never reported to the log,
 * because it extends HttpException.
 */
class ApiException extends HttpException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly array $details = [],
    ) {
        parent::__construct($errorCode->status(), $errorCode->message());
    }

    public static function invalidField(string $field, string $message): self
    {
        return new self(ErrorCode::ValidationFailed, ['fields' => [$field => [$message]]]);
    }

    /**
     * @return array{code: string, message: string, details: object}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->errorCode->value,
            'message' => $this->errorCode->message(),
            'details' => (object) $this->details,
        ];
    }
}
