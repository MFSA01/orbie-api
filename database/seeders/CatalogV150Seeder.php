<?php

namespace Database\Seeders;

use App\Catalog\ActiveCatalog;
use App\Catalog\FrontendContractGuard;
use App\Catalog\GlbStore;
use App\Catalog\Product;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Loads catalog 1.5.0 from docs/fixtures into an empty database, or upgrades one that holds 1.4.0.
 *
 * Names, prices, stock, status and archived colors are never changed on rows that exist. The models and looks of
 * the resin letters are replaced once, by the run that activates 1.5.0; later runs keep what admins made of them.
 */
class CatalogV150Seeder extends Seeder
{
    /** @var array<string, array{glb_path: string, glb_r2_key: string, glb_byte_size: int, glb_sha256: string}> */
    private array $files = [];

    /**
     * Run the database seeds.
     */
    public function run(FrontendContractGuard $guard, ActiveCatalog $active): void
    {
        $manifest = $this->read('manifest');
        $version = $manifest['fixtureIdentity']['catalogVersion'];

        foreach ($this->read('checksums')['files'] as $file) {
            if ($file['role'] === 'glb') {
                $path = substr($file['repoTargetPath'], strlen('public/'));
                $this->files[$path] = [
                    'glb_path' => $path,
                    'glb_r2_key' => GlbStore::key($version, $file['sha256']),
                    'glb_byte_size' => $file['bytes'],
                    'glb_sha256' => $file['sha256'],
                ];
            }
        }

        DB::transaction(function () use ($manifest, $guard, $active): void {
            // The lock CatalogEditor takes, so that no admin change happens in between.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['catalog']);

            $release = $this->release($manifest['fixtureIdentity']);
            $upgrading = ! $release->is_active;
            $colors = $this->seedColors($manifest['products']);

            foreach ($manifest['products'] as $index => $product) {
                $this->seedProduct($product, $index, $colors, $upgrading);
            }
            if ($upgrading) {
                $this->activate($release, $manifest);
            }

            $guard->check();
            DB::afterCommit($active->flush(...));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $fixture): array
    {
        return json_decode(file_get_contents(config("catalog.fixtures.$fixture")), true, flags: JSON_THROW_ON_ERROR);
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
    private function seedProduct(array $product, int $index, array $colors, bool $upgrading): void
    {
        $letter = Product::isLicheraLetter($product['id']);
        $model = [
            ...$this->files[$product['glbPath']],
            'variant_paths' => null,
            'dimensions_mm' => $product['dimensionsMm'],
            'anchors' => $product['anchors'],
            'default_color_id' => $product['defaultColorId'],
        ];

        $row = CatalogProduct::withTrashed()->firstOrCreate(['product_id' => $product['id']], [
            ...$model,
            'role' => $product['role'],
            // The fixture lists every role; the column only the extra ones.
            'additional_roles' => isset($product['allowedRoles']) ? array_values(array_diff($product['allowedRoles'], [$product['role']])) : null,
            'collection' => $letter ? 'lichera-artisan' : 'orbie-core',
            'name_id' => $product['nameId'],
            'name_en' => $product['nameEn'],
            'selectable' => $product['selectable'],
            'material' => $product['material'],
            'unit_price_idr' => $product['unitPriceIdr'],
            'fulfillment_type' => $letter ? 'preorder_resin' : 'ready',
            'chain_links' => $product['chainLinks'] ?? null,
            'sort_order' => $index,
        ]);
        $this->change($row, ['sort_order' => $index, ...($letter && $upgrading ? $model : [])]);

        foreach ($product['allowedColors'] as $position => $color) {
            $look = Arr::only($color, ['hex', 'metalness', 'roughness']);
            $entry = CatalogProductColor::firstOrCreate(
                ['catalog_product_id' => $row->id, 'catalog_color_id' => $colors[$color['colorId']]],
                [...$look, 'sort_order' => $position],
            );
            if ($letter) {
                $this->change($entry, ['sort_order' => $position, ...($upgrading ? $look : [])]);
            }
        }
    }

    /**
     * The active release of this version, else one an admin drafted, else a new one.
     *
     * @param  array<string, mixed>  $identity
     */
    private function release(array $identity): CatalogRelease
    {
        $key = [
            'catalog_id' => $identity['catalogId'],
            'catalog_version' => $identity['catalogVersion'],
            'fixture_version' => $identity['fixtureVersion'],
        ];

        return CatalogRelease::where($key)->orderByDesc('is_active')->orderBy('created_at')->first() ?? new CatalogRelease([...$key, 'is_active' => false]);
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function activate(CatalogRelease $release, array $manifest): void
    {
        // Only one release may be active at any moment.
        CatalogRelease::where('is_active', true)->update(['is_active' => false]);

        $release->fill([
            'starter_id' => $manifest['fixtureIdentity']['starterId'],
            'starter_payload_v3' => $this->read('starter'),
            'placement_policy' => $manifest['digitalDecorativePlacementPolicy'],
            'compatibility_rules' => $manifest['digitalCompatibilityRules'],
            'fixture_identity' => Arr::except($manifest['fixtureIdentity'], ['starterId', 'fixtureVersion', 'catalogId', 'catalogVersion']),
            'coordinate_system' => $manifest['coordinateSystem'],
            'asset_integrity' => $manifest['assetIntegrity'],
            'expected_initial_counts' => $manifest['expectedInitialCounts'],
            'is_active' => true,
            'published_at' => now(),
        ])->save();
    }

    /**
     * Writes only real differences. PostgreSQL reorders the keys of jsonb, which Eloquent would take for a change.
     *
     * @param  array<string, mixed>  $values
     */
    private function change(Model $row, array $values): void
    {
        $row->fill(array_filter($values, fn (mixed $value, string $key) => $value != $row->$key, ARRAY_FILTER_USE_BOTH))->save();
    }
}
