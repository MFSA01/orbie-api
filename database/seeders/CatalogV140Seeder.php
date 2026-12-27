<?php

namespace Database\Seeders;

use App\Catalog\GlbStore;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Loads the superseded catalog 1.4.0 from its own fixtures, only so that tests can upgrade from it.
 * Use CatalogV150Seeder for real databases.
 */
class CatalogV140Seeder extends Seeder
{
    /** @var array<string, array{glb_path: string, glb_r2_key: string, byte_size: int, sha256: string}> */
    private array $files = [];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $manifest = $this->read('manifest');
        $version = $manifest['fixtureIdentity']['catalogVersion'];

        foreach ($this->read('checksums')['files'] as $file) {
            if ($file['role'] === 'glb') {
                $path = substr($file['repoTargetPath'], strlen('public/'));
                $this->files[$path] = [
                    'glb_path' => $path,
                    'glb_r2_key' => GlbStore::key($version, $file['sha256']),
                    'byte_size' => $file['bytes'],
                    'sha256' => $file['sha256'],
                ];
            }
        }

        DB::transaction(function () use ($manifest): void {
            $colors = $this->seedColors($manifest['products']);

            foreach ($manifest['products'] as $index => $product) {
                $this->seedProduct($product, $index, $colors);
            }

            $this->seedRelease($manifest);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $fixture): array
    {
        // Always the old files, never the current ones the config points to.
        $path = base_path('docs/fixtures/v1.4.0/'.basename(config("catalog.fixtures.$fixture")));

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array<string, mixed>>  $products
     * @return array<string, string> color id => row id
     */
    private function seedColors(array $products): array
    {
        $ids = [];
        foreach (Arr::flatten(array_column($products, 'allowedColors'), 1) as $color) {
            $ids[$color['colorId']] ??= CatalogColor::withTrashed()->firstOrCreate(['color_id' => $color['colorId']], [
                'label_id' => $color['labelId'],
                'label_en' => $color['labelEn'],
                'hex' => $color['hex'],
                'material_profile' => Arr::only($color, ['metalness', 'roughness']),
            ])->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $product
     * @param  array<string, string>  $colors
     */
    private function seedProduct(array $product, int $index, array $colors): void
    {
        $file = $this->files[$product['glbPath']];
        $resin = $product['material'] === 'resin';

        $row = CatalogProduct::withTrashed()->firstOrCreate(['product_id' => $product['id']], [
            'role' => $product['role'],
            // The fixture lists every role; the column only the extra ones.
            'additional_roles' => isset($product['allowedRoles']) ? array_values(array_diff($product['allowedRoles'], [$product['role']])) : null,
            'collection' => $resin ? 'lichera-artisan' : 'orbie-core',
            'name_id' => $product['nameId'],
            'name_en' => $product['nameEn'],
            'selectable' => $product['selectable'],
            'material' => $product['material'],
            'dimensions_mm' => $product['dimensionsMm'],
            'unit_price_idr' => $product['unitPriceIdr'],
            'fulfillment_type' => $resin ? 'preorder_resin' : 'ready',
            'default_color_id' => $product['defaultColorId'],
            'glb_path' => $product['glbPath'],
            'glb_r2_key' => $file['glb_r2_key'],
            'glb_byte_size' => $file['byte_size'],
            'glb_sha256' => $file['sha256'],
            'variant_paths' => isset($product['variantPaths']) ? array_map(fn (string $path) => $this->files[$path], $product['variantPaths']) : null,
            'chain_links' => $product['chainLinks'] ?? null,
            'anchors' => $product['anchors'],
            'sort_order' => $index,
        ]);

        foreach ($product['allowedColors'] as $position => $color) {
            CatalogProductColor::firstOrCreate(
                ['catalog_product_id' => $row->id, 'catalog_color_id' => $colors[$color['colorId']]],
                [...Arr::only($color, ['hex', 'metalness', 'roughness']), 'sort_order' => $position],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function seedRelease(array $manifest): void
    {
        $identity = $manifest['fixtureIdentity'];

        CatalogRelease::firstOrCreate([
            'catalog_id' => $identity['catalogId'],
            'catalog_version' => $identity['catalogVersion'],
            'fixture_version' => $identity['fixtureVersion'],
        ], [
            'starter_id' => $identity['starterId'],
            'starter_payload_v3' => $this->read('starter'),
            'placement_policy' => $manifest['digitalDecorativePlacementPolicy'],
            'compatibility_rules' => $manifest['digitalCompatibilityRules'],
            'fixture_identity' => Arr::except($identity, ['starterId', 'fixtureVersion', 'catalogId', 'catalogVersion']),
            'coordinate_system' => $manifest['coordinateSystem'],
            'asset_integrity' => $manifest['assetIntegrity'],
            'expected_initial_counts' => $manifest['expectedInitialCounts'],
            'is_active' => CatalogRelease::where('is_active', true)->doesntExist(),
            'published_at' => now(),
        ]);
    }
}
