<?php

namespace Tests\Feature\Catalog;

use App\Catalog\CatalogEditor;
use App\Catalog\CatalogRuleViolation;
use App\Catalog\ManifestAssembler;
use App\Enums\CatalogStatus;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use App\Models\CatalogRelease;
use App\Models\SavedDesign;
use Database\Seeders\CatalogV140Seeder;
use Database\Seeders\CatalogV150Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Glb;

/**
 * Upgrades a database that has been running catalog 1.4.0.
 */
class CatalogUpgradeTest extends CatalogTestCase
{
    use RefreshDatabase;

    private const ADMIN_COLUMNS = [
        'product_id', 'unit_price_idr', 'name_id', 'name_en', 'stock_qty', 'status', 'deleted_at', 'fulfillment_type', 'po_lead_time_days',
    ];

    protected function useDatabaseCatalog(): void
    {
        config(['catalog.source' => 'database', 'filesystems.disks.r2_catalog.url' => 'https://cdn.example.test']);
        Storage::fake('r2_catalog', ['url' => 'https://cdn.example.test']);
        $this->seed(CatalogV140Seeder::class);
    }

    public function test_it_starts_from_the_old_catalog(): void
    {
        $this->assertSame(18, CatalogProduct::count());
        $this->assertSame('1.4.0', CatalogRelease::sole()->catalog_version);
    }

    public function test_the_upgrade_keeps_the_work_of_admins_and_saved_designs(): void
    {
        $this->actAsAdmin();
        $old = json_decode(file_get_contents(base_path('docs/fixtures/v1.4.0/real-assets-v1_starter_v3.json')));
        SavedDesign::factory()->create(['catalog_version_snapshot' => '1.4.0', 'payload_v3' => $old]);
        $admin = $this->adminValues();
        $designs = $this->rows('saved_designs');
        $archived = $this->archivedColors();
        $this->assertCount(3, $archived);

        $this->seed(CatalogV150Seeder::class);
        $first = $this->everything();
        $this->travel(1)->hours();
        $this->seed(CatalogV150Seeder::class);

        $this->assertEquals($first, $this->everything());
        $this->assertEquals($admin, array_intersect_key($this->adminValues(), $admin));
        $this->assertEquals($designs, $this->rows('saved_designs'));
        $this->assertSame($archived, $this->archivedColors());
        $this->assertSame([41, 24, 340], [CatalogProduct::withTrashed()->count(), CatalogColor::count(), CatalogProductColor::count()]);
        $this->assertSame(['1.4.0' => false, '1.5.0' => true], CatalogRelease::orderBy('catalog_version')->pluck('is_active', 'catalog_version')->all());
    }

    public function test_an_upgraded_catalog_equals_a_fresh_one(): void
    {
        // A look and an order the fixture does not have.
        $entry = $this->entry('charm-lichera-letter-k', 'lichera-violet-allure');
        $entry->update(['hex' => '#123456', 'sort_order' => 0]);

        $this->seed(CatalogV150Seeder::class);

        $manifest = json_decode(json_encode($this->app->make(ManifestAssembler::class)->manifest()), true);
        $this->assertSame(self::canonical($this->fixture()), self::canonical($manifest));

        $inventory = array_column($this->fixture('detached-checksums-wp1')['files'], null, 'repoTargetPath');
        foreach (['k', 'o', 'f', 'a'] as $letter) {
            $row = CatalogProduct::where('product_id', "charm-lichera-letter-$letter")->sole();
            $file = $inventory["public/$row->glb_path"];
            $this->assertSame([$file['sha256'], $file['bytes'], "assets/v1.5.0/{$file['sha256']}.glb"], [$row->glb_sha256, $row->glb_byte_size, $row->glb_r2_key]);
            $this->assertNull($row->variant_paths);
            $this->assertSame(['lichera-artisan', 'preorder_resin', null], [$row->collection, $row->fulfillment_type->value, $row->stock_qty]);
        }
    }

    public function test_later_runs_keep_looks_and_models_admins_changed_after_the_upgrade(): void
    {
        $this->seed(CatalogV150Seeder::class);
        $editor = $this->app->make(CatalogEditor::class);
        $editor->update($this->entry('charm-lichera-letter-k', 'lichera-frozen'), ['hex' => '#ABCDEF']);
        $editor->replaceGlb('assets/glb/lichera/letters/Charm_04_Lichera_K.glb', $glb = Glb::make());

        $this->seed(CatalogV150Seeder::class);

        $this->assertSame('#ABCDEF', $this->entry('charm-lichera-letter-k', 'lichera-frozen')->hex);
        $this->assertSame(hash('sha256', $glb), CatalogProduct::where('product_id', 'charm-lichera-letter-k')->value('glb_sha256'));
    }

    public function test_a_draft_of_the_new_version_is_completed_and_published(): void
    {
        $draft = $this->app->make(CatalogEditor::class)->draftRelease(CatalogRelease::sole(), '1.5.0', '2.5.0');

        $this->seed(CatalogV150Seeder::class);

        $this->assertSame([$draft->id], CatalogRelease::where('is_active', true)->pluck('id')->all());
        $this->assertSame(2, CatalogRelease::count());
    }

    public function test_the_new_catalog_is_served_at_once(): void
    {
        $this->getJson('/api/v1/catalog/active')->assertOk()->assertJsonCount(18, 'data.manifest.products');

        // RefreshDatabase keeps a transaction open; afterCommit still runs for the seeder's own one.
        $this->seed(CatalogV150Seeder::class);

        $this->getJson('/api/v1/catalog/active')->assertOk()->assertJsonCount(41, 'data.manifest.products');
    }

    public function test_a_catalog_the_frontend_would_reject_is_rolled_back_completely(): void
    {
        CatalogProduct::where('product_id', 'base-01-star-ring')->update(['selectable' => false]);
        $before = $this->everything();

        try {
            $this->seed(CatalogV150Seeder::class);
            $this->fail('The upgrade was committed.');
        } catch (CatalogRuleViolation $e) {
            $this->assertStringContainsString('base-01-star-ring', $e->getMessage());
        }

        $this->assertEquals($before, $this->everything());
    }

    private function actAsAdmin(): void
    {
        CatalogProduct::where('product_id', 'charm-lichera-letter-k')->update([
            'unit_price_idr' => 7777, 'name_id' => 'Huruf K', 'name_en' => 'Letter K', 'stock_qty' => 4, 'fulfillment_type' => 'ready', 'po_lead_time_days' => 9,
        ]);
        CatalogProduct::where('product_id', 'charm-lichera-letter-o')->update(['status' => CatalogStatus::Archived]);
        CatalogProduct::where('product_id', 'chain-01-metal-extender-4link')->update(['unit_price_idr' => 1, 'stock_qty' => 0]);
        CatalogProduct::where('product_id', 'base-01-star-ring')->sole()->delete();
        $this->entry('charm-lichera-letter-k', 'lichera-violet-allure')->update(['status' => CatalogStatus::Archived]);
        $this->entry('base-02-round-spring-ring', 'pink')->update(['status' => CatalogStatus::Archived]);
        CatalogColor::where('color_id', 'ungu')->update(['status' => CatalogStatus::Archived]);
    }

    private function entry(string $productId, string $colorId): CatalogProductColor
    {
        return CatalogProduct::where('product_id', $productId)->sole()->colors->sole(fn (CatalogProductColor $entry) => $entry->color->color_id === $colorId);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminValues(): array
    {
        return DB::table('catalog_products')->get(self::ADMIN_COLUMNS)->keyBy('product_id')->all();
    }

    /**
     * @return list<string>
     */
    private function archivedColors(): array
    {
        return [
            ...DB::table('catalog_product_colors')->where('status', 'archived')->orderBy('id')->pluck('id'),
            ...DB::table('catalog_colors')->where('status', 'archived')->orderBy('id')->pluck('id'),
        ];
    }

    /**
     * @return array<string, list<object>>
     */
    private function everything(): array
    {
        $tables = ['catalog_releases', 'catalog_colors', 'catalog_products', 'catalog_product_colors', 'saved_designs', 'users'];

        return array_combine($tables, array_map($this->rows(...), $tables));
    }

    /**
     * @return list<object>
     */
    private function rows(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()->all();
    }
}
