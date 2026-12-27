<?php

namespace Tests\Feature\Catalog;

use App\Catalog\ManifestAssembler;
use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use App\Models\User;
use Database\Seeders\CatalogV150Seeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

class CatalogSeederTest extends CatalogTestCase
{
    public function test_it_loads_the_golden_catalog(): void
    {
        $products = CatalogProduct::all();
        $keys = $products->flatMap(fn (CatalogProduct $p) => [$p->glb_r2_key, ...array_column($p->variant_paths ?? [], 'glb_r2_key')]);
        $starter = CatalogRelease::sole()->starter_payload_v3;

        $this->assertCount(41, $products);
        $this->assertSame(97, $products->sum(fn (CatalogProduct $p) => count($p->anchors)));
        $this->assertCount(39, $keys->unique());
        $this->assertSame(24, CatalogColor::count());
        $this->assertSame(340, CatalogProductColor::count());
        $this->assertSame(['base' => 4, 'chain' => 4, 'charm' => 29, 'connector' => 4], $products->countBy('role')->sortKeys()->all());
        $this->assertTrue($products->every('selectable'));
        $this->assertSame(8180, array_sum(array_map(
            fn (array $i) => $products->firstWhere('product_id', $i['productId'])->unit_price_idr, $starter['instances'],
        )));
    }

    public function test_the_manifest_survives_the_round_trip(): void
    {
        $manifest = json_decode(json_encode($this->app->make(ManifestAssembler::class)->manifest()), true);

        $this->assertSame(self::canonical($this->fixture()), self::canonical($manifest));
        $this->assertSame(array_column($this->fixture()['products'], 'id'), array_column($manifest['products'], 'id'));
    }

    public function test_the_same_color_keeps_its_own_look_on_every_product(): void
    {
        $white = CatalogProductColor::query()
            ->join('catalog_colors', 'catalog_colors.id', '=', 'catalog_product_colors.catalog_color_id')
            ->where('color_id', 'putih')->distinct()->pluck('catalog_product_colors.hex')->sort()->values()->all();

        $this->assertSame(['#F4F5F7', '#F5F6FA', '#FFFFFF'], $white);
    }

    public function test_hashes_and_sizes_come_from_the_detached_inventory(): void
    {
        $used = array_column($this->fixture()['products'], 'glbPath');
        $expected = [];
        foreach ($this->fixture('detached-checksums-wp1')['files'] as $file) {
            if (in_array(substr($file['repoTargetPath'], strlen('public/')), $used, true)) {
                $expected[substr($file['repoTargetPath'], strlen('public/'))] = [$file['sha256'], $file['bytes']];
            }
        }

        $actual = [];
        foreach (CatalogProduct::all() as $product) {
            $actual[$product->glb_path] = [$product->glb_sha256, $product->glb_byte_size];
            foreach ($product->variant_paths ?? [] as $variant) {
                $actual[$variant['glb_path']] = [$variant['sha256'], $variant['byte_size']];
            }
        }
        ksort($expected);
        ksort($actual);

        $this->assertSame($expected, $actual);
    }

    public function test_seeding_again_keeps_the_work_of_admins(): void
    {
        $before = $this->counts();
        CatalogProduct::where('product_id', 'charm-03-mini-star')->update(['unit_price_idr' => 777, 'status' => CatalogStatus::Archived]);
        CatalogProduct::where('product_id', 'base-01-star-ring')->sole()->delete();
        CatalogColor::where('color_id', 'emas')->update(['label_id' => 'Emas Tua']);

        $this->seed(CatalogV150Seeder::class);

        $this->assertSame($before, $this->counts());
        $charm = CatalogProduct::where('product_id', 'charm-03-mini-star')->sole();
        $this->assertSame([777, CatalogStatus::Archived], [$charm->unit_price_idr, $charm->status]);
        $this->assertTrue(CatalogProduct::onlyTrashed()->where('product_id', 'base-01-star-ring')->exists());
        $this->assertSame('Emas Tua', CatalogColor::where('color_id', 'emas')->value('label_id'));
    }

    public function test_production_never_gets_the_user_with_a_known_password(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();
        $this->assertSame(0, User::count());

        $this->app['env'] = 'testing';
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();
        $this->assertSame(['test@example.com'], User::pluck('email')->all());
    }

    private function counts(): array
    {
        return array_map(
            fn (string $table) => DB::table($table)->count(),
            ['catalog_releases', 'catalog_colors', 'catalog_products', 'catalog_product_colors'],
        );
    }
}
