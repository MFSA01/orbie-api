<?php

namespace App\Catalog;

use App\Enums\CatalogStatus;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use Illuminate\Support\Collection;

/**
 * Rebuilds the frontend's manifest format from the catalog tables.
 *
 * Archived products stay in it: the frontend accepts only the complete catalog, and existing designs need them.
 */
class ManifestAssembler
{
    public const LICHERA_SERIES = 'lichera-artisan';

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        $release = CatalogRelease::where('is_active', true)->first() ?? throw new ApiException(ErrorCode::CatalogUnavailable);

        return [
            'fixtureIdentity' => [
                ...$release->fixture_identity,
                'starterId' => $release->starter_id,
                'fixtureVersion' => $release->fixture_version,
                'catalogId' => $release->catalog_id,
                'catalogVersion' => $release->catalog_version,
            ],
            'coordinateSystem' => $release->coordinate_system,
            'assetIntegrity' => $release->asset_integrity,
            'digitalCompatibilityRules' => $release->compatibility_rules,
            'digitalDecorativePlacementPolicy' => $release->placement_policy,
            'expectedInitialCounts' => $release->expected_initial_counts,
            'products' => $this->products()->map($this->product(...))->all(),
            'initialSavedDesignV3' => $release->starter_payload_v3,
        ];
    }

    /**
     * Every published product, archived ones included.
     *
     * @return Collection<int, CatalogProduct>
     */
    public function products(): Collection
    {
        return CatalogProduct::withTrashed()->where('status', '!=', CatalogStatus::Draft)
            ->with('colors.color')->orderBy('sort_order')->orderBy('product_id')->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function product(CatalogProduct $product): array
    {
        return [
            'id' => $product->product_id,
            'nameEn' => $product->name_en,
            'nameId' => $product->name_id,
            'role' => $product->role,
            'selectable' => $product->selectable,
            'glbPath' => $product->glb_path,
            'dimensionsMm' => $product->dimensions_mm,
            'material' => $product->material,
            'unitPriceIdr' => $product->unit_price_idr,
            'defaultColorId' => $product->default_color_id,
            'allowedColors' => $product->colors->map(fn (CatalogProductColor $entry) => [
                'colorId' => $entry->color->color_id,
                'labelId' => $entry->color->label_id,
                'labelEn' => $entry->color->label_en,
                'hex' => $entry->hex,
                'metalness' => $entry->metalness,
                'roughness' => $entry->roughness,
            ])->all(),
            'anchors' => $product->anchors,
            // The frontend rejects these keys when they are present but empty.
            ...($product->chain_links === null ? [] : ['chainLinks' => $product->chain_links]),
            ...($product->variants() === null ? [] : ['variantPaths' => array_map(fn (array $v) => $v['glb_path'], $product->variants())]),
            ...($product->additional_roles === null ? [] : ['allowedRoles' => [$product->role, ...$product->additional_roles]]),
            ...(Product::isLicheraLetter($product->product_id) ? ['series' => self::LICHERA_SERIES] : []),
        ];
    }
}
