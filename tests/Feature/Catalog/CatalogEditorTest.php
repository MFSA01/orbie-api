<?php

namespace Tests\Feature\Catalog;

use App\Catalog\CatalogEditor;
use App\Catalog\CatalogRuleViolation;
use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Closure;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\Glb;

class CatalogEditorTest extends CatalogTestCase
{
    public function test_an_allowed_change_is_public_immediately(): void
    {
        $this->getJson('/api/v1/catalog/active')->assertOk();

        $this->editor()->update($this->product('base-01-star-ring'), [
            'unit_price_idr' => 12500, 'name_id' => 'Bintang', 'name_en' => 'Star', 'material' => 'brass', 'stock_qty' => 3,
        ]);

        $data = $this->getJson('/api/v1/catalog/active')->assertOk()->json('data');
        $product = array_column($data['manifest']['products'], null, 'id')['base-01-star-ring'];
        $this->assertSame([12500, 'Bintang', 'Star', 'brass'], [$product['unitPriceIdr'], $product['nameId'], $product['nameEn'], $product['material']]);
        $this->assertSame(3, $data['products']['base-01-star-ring']['stockQty']);
    }

    #[DataProvider('breakingChanges')]
    public function test_changes_the_frontend_would_reject_are_rolled_back(string $productId, Closure $change): void
    {
        $product = $this->product($productId);
        $before = $product->getAttributes();
        $change = $change($product);

        try {
            $this->editor()->update($product, $change);
            $this->fail('The change was saved.');
        } catch (CatalogRuleViolation $e) {
            $this->assertStringContainsString($productId, $e->getMessage());
        }

        $this->assertEquals($before, $this->product($productId)->getAttributes());
    }

    public static function breakingChanges(): array
    {
        $change = fn (array $values) => fn () => $values;

        return [
            'id' => ['base-01-star-ring', $change(['product_id' => 'base-01-star'])],
            'role' => ['base-01-star-ring', $change(['role' => 'charm'])],
            'not selectable' => ['base-01-star-ring', $change(['selectable' => false])],
            'model path' => ['base-01-star-ring', $change(['glb_path' => 'assets/glb/Other.glb'])],
            'default color' => ['connector-01-jump-ring-10mm', $change(['default_color_id' => 'gold'])],
            'back to draft' => ['base-01-star-ring', $change(['status' => CatalogStatus::Draft])],
            'moved anchor' => ['base-01-star-ring', function (CatalogProduct $p) {
                $anchors = $p->anchors;
                $anchors[0]['id'] = 'elsewhere';

                return ['anchors' => $anchors];
            }],
            'lost extra role' => ['connector-03-split-ring', $change(['additional_roles' => null])],
            'chain links' => ['chain-01-metal-extender-50mm', $change(['chain_links' => null])],
            'variants' => ['base-04-lobster-clasp', $change(['variant_paths' => ['silver' => ['glb_path' => 'assets/glb/Base_01.glb', 'glb_r2_key' => 'x', 'byte_size' => 1, 'sha256' => 'x']]])],
            'position in the list' => ['base-01-star-ring', $change(['sort_order' => 99])],
            'empty name' => ['base-01-star-ring', $change(['name_id' => ' '])],
            'dimension as text' => ['base-01-star-ring', fn (CatalogProduct $p) => ['dimensions_mm' => array_map(strval(...), $p->dimensions_mm)]],
            'dimension of zero' => ['base-01-star-ring', fn (CatalogProduct $p) => ['dimensions_mm' => array_map(fn () => 0, $p->dimensions_mm)]],
            'dimension removed' => ['base-01-star-ring', fn (CatalogProduct $p) => ['dimensions_mm' => array_slice($p->dimensions_mm, 1)]],
        ];
    }

    public function test_a_draft_cannot_be_activated(): void
    {
        $draft = $this->editor()->createDraft([
            'product_id' => 'charm-90-moon', 'role' => 'charm', 'name_id' => 'Bulan', 'name_en' => 'Moon', 'material' => 'acrylic',
            'dimensions_mm' => ['height' => 12.5], 'unit_price_idr' => 1000, 'default_color_id' => 'gold',
        ], Glb::make());

        $this->assertSame([CatalogStatus::Draft, 'assets/glb/charm-90-moon.glb'], [$draft->status, $draft->glb_path]);
        Storage::disk('r2_catalog')->assertExists($draft->glb_r2_key);
        $this->assertCount(41, $this->getJson('/api/v1/catalog/active')->json('data.manifest.products'));

        foreach ([CatalogStatus::Active, CatalogStatus::Archived] as $status) {
            $this->assertViolation(fn () => $this->editor()->update($draft, ['status' => $status]), 'charm-90-moon');
            $this->assertSame(CatalogStatus::Draft, $this->product('charm-90-moon')->status);
        }
    }

    public function test_archiving_and_activating_a_product(): void
    {
        foreach ([CatalogStatus::Archived, CatalogStatus::Active] as $status) {
            $this->editor()->update($this->product('charm-03-mini-star'), ['status' => $status]);

            $this->assertSame($status->value, $this->getJson('/api/v1/catalog/active')->json('data.products.charm-03-mini-star.status'));
        }
    }

    public function test_color_looks_may_change_except_white_hardware(): void
    {
        $gold = $this->entry('connector-01-jump-ring-10mm', 'gold');
        $this->editor()->update($gold, ['hex' => '#ABCDEF', 'metalness' => 0.5, 'roughness' => 0.25]);
        $this->assertSame('#ABCDEF', $gold->refresh()->hex);

        $white = $this->entry('connector-01-jump-ring-10mm', 'putih');
        $this->assertViolation(fn () => $this->editor()->update($white, ['hex' => '#FFFFFE']), 'connector-01-jump-ring-10mm');
        $this->assertSame('#FFFFFF', $white->refresh()->hex);

        // The same color on a product that is not hardware has no fixed look.
        $other = CatalogProductColor::where('catalog_color_id', $white->catalog_color_id)
            ->whereHas('product', fn ($q) => $q->where('role', '!=', 'connector')->where('product_id', '!=', 'base-04-lobster-clasp'))->firstOrFail();
        $this->editor()->update($other, ['hex' => '#EEEEEE']);
        $this->assertSame('#EEEEEE', $other->refresh()->hex);
    }

    public function test_a_default_color_cannot_be_archived(): void
    {
        $default = $this->entry('connector-01-jump-ring-10mm', 'silver');
        $this->assertViolation(fn () => $this->editor()->update($default, ['status' => CatalogStatus::Archived]), 'warna bawaan');
        $this->assertViolation(fn () => $this->editor()->update($default->color, ['status' => CatalogStatus::Archived]), 'warna bawaan');

        $this->editor()->update($this->entry('connector-01-jump-ring-10mm', 'gold'), ['status' => CatalogStatus::Archived]);
        $this->assertSame(['gold'], $this->getJson('/api/v1/catalog/active')->json('data.products.connector-01-jump-ring-10mm.archivedColorIds'));
    }

    public function test_renaming_a_color_shows_on_every_product(): void
    {
        $this->editor()->update(CatalogColor::where('color_id', 'gold')->sole(), ['label_id' => 'Emas Muda']);

        $labels = [];
        foreach ($this->getJson('/api/v1/catalog/active')->json('data.manifest.products') as $product) {
            foreach ($product['allowedColors'] as $color) {
                if ($color['colorId'] === 'gold') {
                    $labels[] = $color['labelId'];
                }
            }
        }
        $this->assertGreaterThan(1, count($labels));
        $this->assertSame(['Emas Muda'], array_values(array_unique($labels)));
    }

    public function test_replacing_a_shared_model_updates_every_product_that_uses_it(): void
    {
        $glb = Glb::make();
        $sha256 = hash('sha256', $glb);
        $chains = CatalogProduct::where('glb_path', 'assets/glb/Chain_01_Link.glb')->get();
        $this->assertCount(3, $chains);
        $old = $chains[0]->glb_r2_key;
        Storage::disk('r2_catalog')->put($old, 'old model');

        $this->editor()->replaceGlb('assets/glb/Chain_01_Link.glb', $glb);

        foreach ($chains as $chain) {
            $chain->refresh();
            $this->assertSame([$sha256, strlen($glb), "assets/v1.5.0/$sha256.glb"], [$chain->glb_sha256, $chain->glb_byte_size, $chain->glb_r2_key]);
        }
        $this->assertSame($glb, Storage::disk('r2_catalog')->get("assets/v1.5.0/$sha256.glb"));
        $this->assertSame('old model', Storage::disk('r2_catalog')->get($old));
        $this->assertSame(
            ['url' => "https://cdn.example.test/assets/v1.5.0/$sha256.glb", 'sha256' => $sha256, 'byteSize' => strlen($glb)],
            $this->getJson('/api/v1/catalog/active')->json('data.assets')['assets/glb/Chain_01_Link.glb'],
        );
    }

    public function test_replacing_the_model_of_one_variant(): void
    {
        $glb = Glb::make();
        // No published product has variants since catalog 1.5.0; a draft still can.
        $before = $this->editor()->createDraft([
            'product_id' => 'charm-90-moon', 'role' => 'charm', 'name_id' => 'Bulan', 'name_en' => 'Moon', 'material' => 'acrylic',
            'dimensions_mm' => ['height' => 12.5], 'unit_price_idr' => 1000, 'default_color_id' => 'gold',
        ], Glb::make(json: '{"asset":{"version":"2.0","generator":"main"}}'));
        $path = 'assets/glb/charm-90-moon-silver.glb';
        $main = ['glb_path' => $before->glb_path, 'glb_r2_key' => $before->glb_r2_key, 'byte_size' => $before->glb_byte_size, 'sha256' => $before->glb_sha256];
        $before->update(['variant_paths' => ['gold' => $main, 'silver' => [...$main, 'glb_path' => $path]]]);
        $before->refresh();

        $this->editor()->replaceGlb($path, $glb);

        $after = $this->product('charm-90-moon');
        $this->assertSame($before->glb_sha256, $after->glb_sha256);
        $this->assertSame(hash('sha256', $glb), collect($after->variant_paths)->firstWhere('glb_path', $path)['sha256']);
        $this->assertSame($before->glb_sha256, collect($after->variant_paths)->firstWhere('glb_path', $before->glb_path)['sha256']);
        $this->assertSame(array_keys($before->variant_paths), array_keys($after->variant_paths));
    }

    public function test_an_invalid_model_changes_nothing(): void
    {
        $this->assertViolation(fn () => $this->editor()->replaceGlb('assets/glb/Base_01.glb', 'not a model'), 'GLB');
        $this->assertSame([], Storage::disk('r2_catalog')->allFiles());
    }

    private function editor(): CatalogEditor
    {
        return $this->app->make(CatalogEditor::class);
    }

    private function product(string $id): CatalogProduct
    {
        return CatalogProduct::where('product_id', $id)->sole();
    }

    private function entry(string $productId, string $colorId): CatalogProductColor
    {
        return $this->product($productId)->colors->sole(fn (CatalogProductColor $entry) => $entry->color->color_id === $colorId);
    }

    private function assertViolation(Closure $change, string $message): void
    {
        try {
            $change();
            $this->fail('The change was saved.');
        } catch (CatalogRuleViolation $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
