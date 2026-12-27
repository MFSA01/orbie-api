<?php

namespace App\Catalog;

final readonly class Product
{
    /**
     * @param  list<string>  $allowedRoles
     * @param  list<string>  $colorIds
     * @param  array<string, Anchor>  $anchors  keyed by anchor id
     */
    public function __construct(
        public string $id,
        public string $role,
        public array $allowedRoles,
        public array $colorIds,
        public array $anchors,
    ) {}

    /** The LICHÉRA resin letters, by id, because admins can change every other hint. */
    public static function isLicheraLetter(string $productId): bool
    {
        return preg_match('/^charm-lichera-letter-[a-z]$/D', $productId) === 1;
    }

    public function canBeBase(): bool
    {
        return $this->role === 'base' || in_array('base', $this->allowedRoles, true);
    }

    /** The single anchor through which this product hangs from its parent. */
    public function inputAnchor(): ?Anchor
    {
        return match ($this->role) {
            'connector' => $this->anchors['inner'] ?? null,
            'chain' => $this->anchors['top-end'] ?? null,
            'charm' => $this->anchors['top-bail'] ?? null,
            default => null,
        };
    }
}
