<?php

namespace Tests\Feature\Catalog;

use App\Catalog\ActiveCatalog;
use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use Illuminate\Support\Facades\Cache;

class ActiveCatalogTest extends CatalogTestCase
{
    private const URL = '/api/v1/catalog/active';

    public function test_it_serves_the_manifest_the_frontend_validates(): void
    {
        $data = $this->getJson(self::URL)->assertOk()->json('data');

        $this->assertSame(['manifest', 'starterDesignV3', 'assets', 'products'], array_keys($data));
        $this->assertSame(self::canonical($this->fixture()), self::canonical($data['manifest']));
        $this->assertSame(self::canonical($this->fixture('real-assets-v1_starter_v3')), self::canonical($data['starterDesignV3']));
    }

    public function test_every_model_has_a_cdn_url_hash_and_size(): void
    {
        $data = $this->getJson(self::URL)->json('data');
        // The inventory also lists models inside the resin, which belong to no product.
        $used = array_column($this->fixture()['products'], 'glbPath');
        $expected = [];
        foreach ($this->fixture('detached-checksums-wp1')['files'] as $file) {
            if (in_array(substr($file['repoTargetPath'], strlen('public/')), $used, true)) {
                $expected[substr($file['repoTargetPath'], strlen('public/'))] = [
                    'url' => "https://cdn.example.test/assets/v1.5.0/{$file['sha256']}.glb",
                    'sha256' => $file['sha256'],
                    'byteSize' => $file['bytes'],
                ];
            }
        }

        $this->assertCount(39, $data['assets']);
        $this->assertEquals($expected, $data['assets']);
        foreach ($data['manifest']['products'] as $product) {
            foreach ([$product['glbPath'], ...array_values($product['variantPaths'] ?? [])] as $path) {
                $this->assertArrayHasKey($path, $data['assets']);
            }
        }
    }

    public function test_urls_are_null_until_the_public_bucket_has_an_address(): void
    {
        config(['filesystems.disks.r2_catalog.url' => null]);

        $assets = $this->getJson(self::URL)->assertOk()->json('data.assets');

        $this->assertSame([null], array_values(array_unique(array_column($assets, 'url'))));
    }

    public function test_sales_information_is_kept_next_to_the_manifest(): void
    {
        CatalogProduct::where('product_id', 'charm-lichera-letter-k')->update(['stock_qty' => 4, 'po_lead_time_days' => 14]);

        $products = $this->getJson(self::URL)->json('data.products');

        $this->assertCount(41, $products);
        $this->assertSame([
            'status' => 'active', 'collection' => 'lichera-artisan', 'stockQty' => 4,
            'fulfillmentType' => 'preorder_resin', 'poLeadTimeDays' => 14, 'archivedColorIds' => [],
        ], $products['charm-lichera-letter-k']);
        $this->assertSame([
            'status' => 'active', 'collection' => 'orbie-core', 'stockQty' => null,
            'fulfillmentType' => 'ready', 'poLeadTimeDays' => null, 'archivedColorIds' => [],
        ], $products['base-01-star-ring']);
    }

    public function test_archived_rows_are_flagged_but_never_missing(): void
    {
        $product = CatalogProduct::where('product_id', 'base-01-star-ring')->sole();
        $product->update(['status' => CatalogStatus::Archived]);
        CatalogProduct::where('product_id', 'charm-03-mini-star')->sole()->delete();
        $entry = CatalogProductColor::whereBelongsTo($product, 'product')->orderByDesc('sort_order')->first();
        $entry->update(['status' => CatalogStatus::Archived]);
        $everywhere = CatalogColor::where('color_id', 'putih')->sole();
        $everywhere->update(['status' => CatalogStatus::Archived]);

        $data = $this->getJson(self::URL)->json('data');

        $this->assertSame(self::canonical($this->fixture()), self::canonical($data['manifest']));
        $this->assertSame('archived', $data['products']['base-01-star-ring']['status']);
        $this->assertSame('archived', $data['products']['charm-03-mini-star']['status']);
        $this->assertContains($entry->color->color_id, $data['products']['base-01-star-ring']['archivedColorIds']);
        $this->assertSame(['putih'], $data['products']['connector-01-jump-ring-10mm']['archivedColorIds']);
    }

    public function test_drafts_stay_private(): void
    {
        $draft = CatalogProduct::first()->replicate()->fill(['product_id' => 'charm-secret', 'status' => CatalogStatus::Draft]);
        $draft->save();

        $response = $this->getJson(self::URL)->assertOk();

        $this->assertCount(41, $response->json('data.manifest.products'));
        $this->assertStringNotContainsString('charm-secret', $response->content());
        $this->getJson('/api/v1/catalog/products/charm-secret')->assertNotFound();
    }

    public function test_browsers_can_cache_and_revalidate(): void
    {
        $first = $this->getJson(self::URL)->assertOk();
        $etag = $first->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $this->assertSame('max-age=300, public', $first->headers->get('Cache-Control'));

        $second = $this->getJson(self::URL, ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertSame('', $second->content());
        $this->assertSame($etag, $second->headers->get('ETag'));

        CatalogProduct::where('product_id', 'base-01-star-ring')->update(['unit_price_idr' => 1]);
        $this->app->make(ActiveCatalog::class)->flush();
        $this->assertNotSame($etag, $this->getJson(self::URL, ['If-None-Match' => $etag])->assertOk()->headers->get('ETag'));
    }

    public function test_the_server_answers_from_its_cache(): void
    {
        $this->getJson(self::URL)->assertOk();
        CatalogProduct::where('product_id', 'base-01-star-ring')->update(['unit_price_idr' => 1]);

        $this->assertNotSame(1, $this->getJson(self::URL)->json('data.manifest.products.0.unitPriceIdr'));

        $this->travel(301)->seconds();
        $this->assertSame(1, $this->getJson(self::URL)->json('data.manifest.products.0.unitPriceIdr'));
    }

    public function test_public_responses_never_set_cookies(): void
    {
        foreach ([self::URL, '/api/v1/catalog/products/base-01-star-ring'] as $url) {
            $response = $this->withHeaders(self::SPA)->getJson($url)->assertOk();

            $this->assertSame([], $response->headers->getCookies());
        }
    }

    public function test_one_product_can_be_read_even_when_archived(): void
    {
        CatalogProduct::where('product_id', 'base-04-lobster-clasp')->update(['status' => CatalogStatus::Archived]);

        $response = $this->getJson('/api/v1/catalog/products/base-04-lobster-clasp')->assertOk();
        $data = $response->json('data');
        $fixture = array_column($this->fixture()['products'], null, 'id')['base-04-lobster-clasp'];

        $this->assertSame(['product', 'assets', 'state'], array_keys($data));
        $this->assertSame(self::canonical($fixture), self::canonical($data['product']));
        $this->assertSame('archived', $data['state']['status']);
        $this->assertEqualsCanonicalizing(array_unique([$fixture['glbPath'], ...array_values($fixture['variantPaths'] ?? [])]), array_keys($data['assets']));
        $this->assertSame('max-age=300, public', $response->headers->get('Cache-Control'));
        $this->getJson('/api/v1/catalog/products/nope')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_letters_are_marked_by_id_and_never_have_variants(): void
    {
        CatalogProduct::where('product_id', 'charm-lichera-letter-k')->update([
            'collection' => 'orbie-core',
            'variant_paths' => ['lichera-frozen' => ['glb_path' => 'assets/glb/old.glb', 'glb_r2_key' => 'x', 'byte_size' => 1, 'sha256' => 'x']],
        ]);
        CatalogProduct::where('product_id', 'base-01-star-ring')->update(['collection' => 'lichera-artisan']);

        $data = $this->getJson(self::URL)->assertOk()->json('data');
        $products = array_column($data['manifest']['products'], null, 'id');

        $this->assertSame('lichera-artisan', $products['charm-lichera-letter-k']['series']);
        $this->assertArrayNotHasKey('variantPaths', $products['charm-lichera-letter-k']);
        $this->assertArrayNotHasKey('assets/glb/old.glb', $data['assets']);
        $this->assertCount(26, array_filter($products, fn (array $p) => isset($p['series'])));
        $this->assertArrayNotHasKey('series', $products['base-01-star-ring']);
    }

    public function test_without_an_active_release_it_answers_503_and_recovers(): void
    {
        CatalogRelease::query()->update(['is_active' => false]);
        Cache::flush();

        $response = $this->getJson(self::URL)->assertStatus(503)->assertJsonPath('error.code', 'CATALOG_UNAVAILABLE');
        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));

        CatalogRelease::query()->update(['is_active' => true]);
        $this->getJson(self::URL)->assertOk();
    }

    public function test_reads_are_throttled(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/catalog/products/nope')->assertNotFound();
        }

        $this->getJson(self::URL)->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
    }
}
