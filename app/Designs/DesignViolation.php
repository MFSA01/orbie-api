<?php

namespace App\Designs;

use App\Enums\ErrorCode;

final readonly class DesignViolation
{
    public function __construct(
        public ErrorCode $code,
        public string $path,
    ) {}

    /**
     * @return array{code: string, path: string, message: string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code->value, 'path' => $this->path, 'message' => $this->code->message()];
    }
}
