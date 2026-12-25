<?php

namespace Tests\Feature\Admin;

use App\Enums\CatalogStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ColorsRelationManager;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Fixtures\Glb;

class ProductResourceTest extends AdminPanelTestCase
{
    public function test_the_list_shows_every_product(): void
    {
        Livewire::test(ListProducts::class)->loadTable()->assertCountTableRecords(18);
    }

    public function test_a_new_price_is_served_immediately(): void
    {
        $this->getJson('/api/v1/catalog/active')->assertOk();

        Livewire::test(EditProduct::class, ['record' => $this->product('base-01-star-ring')->id])
            ->fillForm(['unit_price_idr' => 4321, 'stock_qty' => 7])->call('save')->assertHasNoFormErrors();

        $data = $this->getJson('/api/v1/catalog/active')->json('data');
        $this->assertSame(4321, array_column($data['manifest']['products'], 'unitPriceIdr', 'id')['base-01-star-ring']);
        $this->assertSame(7, $data['products']['base-01-star-ring']['stockQty']);
    }

    public function test_saving_without_changes_keeps_the_catalog_identical(): void
    {
        foreach (CatalogProduct::all() as $product) {
            Livewire::test(EditProduct::class, ['record' => $product->id])->call('save')->assertHasNoFormErrors();
        }

        $this->assertSame(
            self::canonical($this->fixture()),
            self::canonical($this->getJson('/api/v1/catalog/active')->json('data.manifest')),
        );
    }

    public function test_invalid_values_are_reported_on_the_field(): void
    {
        Livewire::test(EditProduct::class, ['record' => $this->product('base-01-star-ring')->id])
            ->fillForm(['unit_price_idr' => -1, 'name_id' => '', 'stock_qty' => -1])->call('save')
            ->assertHasFormErrors(['unit_price_idr', 'name_id', 'stock_qty']);

        foreach (['0', '-3', 'abc', ''] as $size) {
            Livewire::test(CreateProduct::class)->fillForm(['dimensions_mm' => ['height' => $size]])->call('create')
                ->assertHasFormErrors(['dimensions_mm']);
        }
    }

    public function test_structure_of_a_published_product_is_read_only(): void
    {
        $page = Livewire::test(EditProduct::class, ['record' => $this->product('base-01-star-ring')->id]);
        foreach (['product_id', 'role', 'default_color_id'] as $field) {
            $page->assertFormFieldDisabled($field);
        }

        $page->fillForm(['role' => 'charm', 'product_id' => 'other'])->call('save');

        $this->assertSame('base', $this->product('base-01-star-ring')->role);
    }

    public function test_archiving_and_activating(): void
    {
        $product = $this->product('charm-03-mini-star');

        Livewire::test(ListProducts::class)->loadTable()->assertTableActionHidden('activate', $product)->callTableAction('archive', $product);
        $this->assertSame('archived', $this->getJson('/api/v1/catalog/products/charm-03-mini-star')->json('data.state.status'));

        Livewire::test(ListProducts::class)->loadTable()->assertTableActionHidden('archive', $product->refresh())->callTableAction('activate', $product);
        $this->assertSame('active', $this->getJson('/api/v1/catalog/products/charm-03-mini-star')->json('data.state.status'));
    }

    public function test_uploading_a_model_stores_the_hash_computed_on_the_server(): void
    {
        $glb = Glb::make();
        $product = $this->product('chain-01-metal-extender-50mm');

        $this->replace($product, $glb, 'chain.glb')->assertHasNoActionErrors()->assertNotified('Model diganti');

        $hash = hash('sha256', $glb);
        $this->assertSame(3, CatalogProduct::where(['glb_path' => $product->glb_path, 'glb_sha256' => $hash, 'glb_byte_size' => strlen($glb)])->count());
        $this->assertSame($hash, $this->getJson('/api/v1/catalog/active')->json('data.assets')[$product->glb_path]['sha256']);
    }

    public function test_fake_and_oversized_models_are_refused(): void
    {
        $product = $this->product('base-01-star-ring');
        $limit = 2 * 1024 * 1024;

        $this->replace($product, '<?php echo 1;'.str_repeat(' ', 40), 'model.glb')->assertNotified('Tidak bisa disimpan');
        $this->replace($product, Glb::make($limit).' ', 'big.glb')->assertHasActionErrors(['file']);
        $this->assertSame($product->glb_sha256, $product->refresh()->glb_sha256);

        $this->replace($product, Glb::make($limit), 'exact.glb')->assertHasNoActionErrors();
        $this->assertSame($limit, $product->refresh()->glb_byte_size);
    }

    public function test_replacing_a_model_needs_confirmation(): void
    {
        $product = $this->product('base-01-star-ring');

        $this->replace($product, Glb::make(), 'model.glb', confirmed: false)->assertHasActionErrors(['confirmed']);

        $this->assertSame($product->glb_sha256, $product->refresh()->glb_sha256);
    }

    public function test_a_new_product_starts_as_a_hidden_draft_with_editable_colors(): void
    {
        Livewire::test(CreateProduct::class)->fillForm([
            'product_id' => 'charm-90-moon', 'role' => 'charm', 'name_id' => 'Bulan', 'name_en' => 'Moon', 'collection' => 'orbie-core',
            'material' => 'acrylic', 'dimensions_mm' => ['height' => '12.5'], 'unit_price_idr' => 1500, 'fulfillment_type' => 'ready',
            'default_color_id' => 'gold', 'file' => UploadedFile::fake()->createWithContent('moon.glb', Glb::make()),
        ])->call('create')->assertHasNoFormErrors();

        $draft = $this->product('charm-90-moon');
        $this->assertSame([CatalogStatus::Draft, ['height' => 12.5]], [$draft->status, $draft->dimensions_mm]);
        $this->assertCount(18, $this->getJson('/api/v1/catalog/active')->json('data.manifest.products'));

        $colors = ['ownerRecord' => $draft, 'pageClass' => EditProduct::class];
        Livewire::test(ColorsRelationManager::class, $colors)->loadTable()->callTableAction('add', data: [
            'catalog_color_id' => CatalogColor::where('color_id', 'gold')->value('id'), 'hex' => '#D4AF37', 'metalness' => 1, 'roughness' => 0.2,
        ])->assertHasNoTableActionErrors();
        $this->assertSame(1, $draft->colors()->count());

        Livewire::test(ColorsRelationManager::class, [...$colors, 'ownerRecord' => $this->product('base-01-star-ring')])
            ->loadTable()->assertTableActionHidden('add');
    }

    public function test_an_id_that_exists_is_refused(): void
    {
        Livewire::test(CreateProduct::class)->fillForm(['product_id' => 'base-01-star-ring'])->call('create')
            ->assertHasFormErrors(['product_id' => 'unique']);
        Livewire::test(CreateProduct::class)->fillForm(['product_id' => '../Star'])->call('create')
            ->assertHasFormErrors(['product_id']);
    }

    public function test_color_looks_can_be_changed_except_white_hardware(): void
    {
        $product = $this->product('connector-01-jump-ring-10mm');
        $entry = fn (string $color) => $product->colors()->get()->sole(fn (CatalogProductColor $e) => $e->color->color_id === $color);
        $table = fn () => Livewire::test(ColorsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])->loadTable();

        $table()->callTableAction('edit', $entry('gold'), ['hex' => '#ABCDEF', 'metalness' => 0.5, 'roughness' => 0.25])->assertHasNoTableActionErrors();
        $this->assertSame('#ABCDEF', $entry('gold')->hex);

        $table()->callTableAction('edit', $entry('putih'), ['hex' => '#000000'])->assertNotified('Tidak bisa disimpan');
        $this->assertSame('#FFFFFF', $entry('putih')->hex);

        $table()->callTableAction('archive', $entry('silver'))->assertNotified('Tidak bisa disimpan');
        $table()->callTableAction('archive', $entry('gold'));
        $this->assertSame([CatalogStatus::Active, CatalogStatus::Archived], [$entry('silver')->status, $entry('gold')->status]);
    }

    private function product(string $id): CatalogProduct
    {
        return CatalogProduct::where('product_id', $id)->sole();
    }

    private function replace(CatalogProduct $product, string $bytes, string $name, bool $confirmed = true): mixed
    {
        return Livewire::test(EditProduct::class, ['record' => $product->id])->callAction('replaceGlb', [
            'path' => $product->glb_path,
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
            'confirmed' => $confirmed,
        ]);
    }
}
