<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Colors\Pages\ManageColors;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ColorsRelationManager;
use App\Filament\Resources\Releases\Pages\ManageReleases;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\SavedDesignsRelationManager;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogRelease;
use App\Models\SavedDesign;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class CatalogAdminTest extends AdminPanelTestCase
{
    /** Every action on every table and page. A new action has to be added here on purpose. */
    public function test_no_page_offers_a_way_to_delete(): void
    {
        $product = CatalogProduct::firstOrFail();
        $tables = [
            [ListProducts::class, [], ['activate', 'archive', 'edit']],
            [ColorsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class], ['activate', 'add', 'archive', 'edit']],
            [ManageColors::class, [], ['activate', 'archive', 'edit']],
            [ManageReleases::class, [], ['publish']],
            [ListUsers::class, [], ['view']],
            [SavedDesignsRelationManager::class, ['ownerRecord' => auth()->user(), 'pageClass' => ViewUser::class], []],
        ];

        foreach ($tables as [$page, $parameters, $expected]) {
            $table = Livewire::test($page, $parameters)->instance()->getTable();
            $names = array_keys($table->getFlatActions());
            sort($names);
            $this->assertSame($expected, $names, $page);
            $this->assertSame([], $table->getFlatBulkActions(), $page);
        }

        $headers = [
            [ListProducts::class, [], ['create']],
            [CreateProduct::class, [], []],
            [EditProduct::class, ['record' => $product->id], ['replaceGlb']],
            [ManageColors::class, [], ['create']],
            [ManageReleases::class, [], ['draft', 'flush']],
            [ListUsers::class, [], []],
            // Only accounts can be deleted, never anything from the catalog.
            [ViewUser::class, ['record' => auth()->id()], ['edit', 'setPassword', 'delete']],
        ];
        foreach ($headers as [$page, $parameters, $expected]) {
            $names = array_map(fn ($action) => $action->getName(), Livewire::test($page, $parameters)->instance()->getCachedHeaderActions());
            $this->assertSame($expected, $names, $page);
        }

        $this->assertCount(4, Filament::getPanel('admin')->getResources());
    }

    public function test_designs_with_an_archived_product_keep_working(): void
    {
        $owner = auth()->user();
        $design = SavedDesign::factory()->for($owner)->shared()->create();
        $productId = $design->payload_v3->instances[1]->productId;
        $product = CatalogProduct::where('product_id', $productId)->sole();

        Livewire::test(ListProducts::class)->loadTable()->callTableAction('archive', $product);

        $this->withHeaders(self::SPA);
        $payload = $this->starterDesign();
        $this->getJson('/api/v1/designs')->assertOk()->assertJsonPath('data.0.payloadV3.instances.1.productId', $productId);
        $this->putJson("/api/v1/designs/$design->id", ['displayName' => 'Lama', 'payloadV3' => $payload, 'revisionToken' => $design->revision_token])->assertOk();
        $this->getJson('/api/v1/shared/orb-testcode2345')->assertOk()->assertJsonPath('data.payloadV3.instances.1.productId', $productId);
        $archived = $this->getJson("/api/v1/catalog/products/$productId")->assertOk()->json('data');
        $this->assertSame('archived', $archived['state']['status']);
        $this->assertNotEmpty($archived['assets'][$archived['product']['glbPath']]['url']);
        $this->assertContains($productId, array_column($this->getJson('/api/v1/catalog/active')->json('data.manifest.products'), 'id'));
    }

    public function test_colors_can_be_added_renamed_and_archived(): void
    {
        $gold = CatalogColor::where('color_id', 'gold')->sole();
        $page = fn () => Livewire::test(ManageColors::class)->loadTable();

        $page()->callAction('create', [
            'color_id' => 'emerald-test', 'label_id' => 'Zamrud', 'label_en' => 'Emerald', 'hex' => '#50C878',
            'material_profile' => ['metalness' => 1, 'roughness' => 0.2],
        ])->assertHasNoActionErrors();
        $this->assertDatabaseHas('catalog_colors', ['color_id' => 'emerald-test', 'status' => 'active']);

        $page()->callTableAction('edit', $gold, ['label_id' => 'Emas Muda'])->assertHasNoTableActionErrors();
        $this->assertStringContainsString('Emas Muda', $this->getJson('/api/v1/catalog/active')->content());

        $page()->callTableAction('archive', CatalogColor::where('color_id', 'silver')->sole())->assertNotified('Tidak bisa disimpan');
        $this->assertDatabaseHas('catalog_colors', ['color_id' => 'silver', 'status' => 'active']);
    }

    public function test_other_versions_stay_drafts(): void
    {
        $active = CatalogRelease::sole();
        $page = fn () => Livewire::test(ManageReleases::class)->loadTable();

        $page()->callAction('draft', ['catalog_version' => '1.5.0', 'fixture_version' => '2.4.0'])->assertHasNoActionErrors();
        $draft = CatalogRelease::where('catalog_version', '1.5.0')->sole();
        $page()->callTableAction('publish', $draft)->assertNotified('Tidak bisa disimpan');

        $this->assertSame([$active->id], CatalogRelease::where('is_active', true)->pluck('id')->all());
        $page()->assertTableActionHidden('publish', $active);
    }

    public function test_the_cache_can_be_cleared_by_hand(): void
    {
        $this->getJson('/api/v1/catalog/active')->assertOk();
        DB::table('catalog_products')->where('product_id', 'base-01-star-ring')->update(['stock_qty' => 9]);
        $stock = fn () => $this->getJson('/api/v1/catalog/active')->json('data.products.base-01-star-ring.stockQty');
        $this->assertNull($stock());

        Livewire::test(ManageReleases::class)->callAction('flush')->assertNotified('Cache dibersihkan');

        $this->assertSame(9, $stock());
    }
}
