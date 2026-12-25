<?php

namespace App\Designs;

use App\Catalog\Anchor;
use App\Catalog\Product;

/**
 * Port of the product-specific placement rules in orbie-configurator
 * src/domain/semanticGraph.ts (tag cr-studio-02). Keep both in step:
 * tests/Fixtures/parity compares the two implementations.
 */
final class BridgeRules
{
    public const LARGE_RING = 'connector-01-jump-ring-10mm';

    public const SMALL_RING = 'connector-01-jump-ring-6mm';

    /** Last slot of each metal chain; every earlier slot has a following link. */
    private const LAST_METAL_SLOT = [
        'chain-01-metal-extender-4link' => 4,
        'chain-01-metal-extender-50mm' => 14,
        'chain-01-metal-extender-70mm' => 19,
    ];

    private const RESIN_COLORS = [
        'charm-lichera-letter-k' => ['lichera-mystic-veil', 'lichera-violet-allure'],
        'charm-lichera-letter-o' => ['lichera-dreamy-cloud'],
        'charm-lichera-letter-f' => ['lichera-dark-galaxy'],
    ];

    public static function isOutput(Product $product, Anchor $anchor): bool
    {
        if ($anchor->connectorType !== 'ring') {
            return false;
        }

        return match ($product->role) {
            'base' => $anchor->id === 'lower-eye',
            'connector' => $product->canBeBase()
                ? in_array($anchor->id, ['lower-eye', 'left-eye', 'right-eye'], true)
                : $anchor->id === 'outer' || ($product->id === self::LARGE_RING && $anchor->id === 'outer-2'),
            'chain' => $anchor->id === 'bottom-end' || $anchor->role === 'decorative-slot',
            default => false,
        };
    }

    public static function requiresBridge(Product $parent, Anchor $anchor, Product $child): bool
    {
        return $child->role === 'charm' && self::isOutput($parent, $anchor)
            && ($anchor->role === 'decorative-slot'
                || in_array($parent->id, ['connector-03-split-ring', 'connector-02-figure-8'], true));
    }

    public static function permitsChild(Product $parent, Product $child): bool
    {
        return $child->id !== self::SMALL_RING
            || ! in_array($parent->id, ['base-01-star-ring', 'base-02-round-spring-ring', 'base-03-heart-carabiner'], true);
    }

    public static function isResin(string $productId): bool
    {
        return isset(self::RESIN_COLORS[$productId]);
    }

    public static function requiresLargeBridge(string $parentId, string $anchorId, string $childId, string $colorId): bool
    {
        if (! in_array($colorId, self::RESIN_COLORS[$childId] ?? [], true)) {
            return false;
        }

        if (isset(self::LAST_METAL_SLOT[$parentId])) {
            return preg_match('/^link-(\d{2})$/D', $anchorId, $slot) === 1
                && (int) $slot[1] >= 1
                && (int) $slot[1] < self::LAST_METAL_SLOT[$parentId];
        }

        if ($parentId !== 'chain-02-plastic-oval') {
            return false;
        }

        return match ($anchorId) {
            'link-01-left', 'link-01-right', 'link-02-left', 'link-02-right' => true,
            'link-03-left' => $colorId !== 'lichera-violet-allure',
            'link-03-right' => in_array($colorId, ['lichera-dreamy-cloud', 'lichera-dark-galaxy'], true),
            default => false,
        };
    }
}
