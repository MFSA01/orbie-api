<?php

namespace App\Catalog;

final readonly class Anchor
{
    public function __construct(
        public string $id,
        public string $role,
        public string $connectorType,
    ) {}
}
