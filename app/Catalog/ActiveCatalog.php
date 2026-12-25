<?php

namespace App\Catalog;

use App\Enums\CatalogStatus;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * What the public catalog endpoints answer, cached until an admin changes something.
 */
class ActiveCatalog
{
    private const KEY = 'catalog.active';

    public function __construct(
        private readonly ManifestAssembler $assembler,
        private readonly GlbStore $glbs,
    ) {}

    /**
     * @return array{manifest: array<string, mixed>, starterDesignV3: array<string, mixed>, assets: array<string, array{url: ?string, sha256: string, byteSize: int}>, products: array<string, array<string, mixed>>}
     */
    public function all(): array
    {
        return Cache::remember(self::KEY, config('catalog.cache_ttl'), $this->build(...));
    }

    /**
     * @return array{product: array<string, mixed>, assets: array<string, mixed>, state: array<string, mixed>}|null
     */
    public function product(string $productId): ?array
    {
        $catalog = $this->all();
        $product = Arr::first($catalog['manifest']['products'], fn (array $p) => $p['id'] === $productId);

        return $product === null ? null : [
            'product' => $product,
            'assets' => Arr::only($catalog['assets'], [$product['glbPath'], ...array_values($product['variantPaths'] ?? [])]),
            'state' => $catalog['products'][$productId],
        ];
    }

    public function flush(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(): array
    {
        $manifest = $this->assembler->manifest();
        $products = $this->assembler->products();

        return [
            'manifest' => $manifest,
            'starterDesignV3' => $manifest['initialSavedDesignV3'],
            'assets' => $products->flatMap($this->assets(...))->all(),
            'products' => $products->mapWithKeys(fn (CatalogProduct $p) => [$p->product_id => $this->state($p)])->all(),
        ];
    }

    /**
     * @return array<string, array{url: ?string, sha256: string, byteSize: int}>
     */
    private function assets(CatalogProduct $product): array
    {
        $assets = [];
        foreach ($product->files() as $file) {
            $assets[$file['glb_path']] = [
                'url' => $this->glbs->url($file['glb_r2_key']),
                'sha256' => $file['sha256'],
                'byteSize' => $file['byte_size'],
            ];
        }

        return $assets;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(CatalogProduct $product): array
    {
        return [
            'status' => ($product->trashed() ? CatalogStatus::Archived : $product->status)->value,
            'collection' => $product->collection,
            'stockQty' => $product->stock_qty,
            'fulfillmentType' => $product->fulfillment_type->value,
            'poLeadTimeDays' => $product->po_lead_time_days,
            'archivedColorIds' => $product->colors->filter(fn (CatalogProductColor $entry) => $entry->isArchived())
                ->map(fn (CatalogProductColor $entry) => $entry->color->color_id)->values()->all(),
        ];
    }
}
