<?php

namespace Tests\Feature\Admin;

use App\Catalog\ProductPhotos;
use App\Enums\CatalogStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ColorsRelationManager;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Glb;

class ProductResourceTest extends AdminPanelTestCase
{
    public function test_the_list_shows_every_product(): void
    {
        Livewire::test(ListProducts::class)->loadTable()->assertCountTableRecords(41);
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
        $this->assertCount(41, $this->getJson('/api/v1/catalog/active')->json('data.manifest.products'));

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

    public function test_every_product_is_in_one_category_tab(): void
    {
        $tabs = Livewire::test(ListProducts::class)->assertSet('activeTab', 'all')->instance()->getCachedTabs();
        $this->assertSame(
            ['all' => 'Semua', 'base' => 'Base', 'connector' => 'Konektor', 'chain' => 'Rantai', 'charm' => 'Charm'],
            array_map(fn ($tab) => $tab->getLabel(), $tabs),
        );

        $this->list()->assertCountTableRecords(41);
        foreach (['base', 'connector', 'chain', 'charm'] as $role) {
            [$inside, $outside] = CatalogProduct::all()->partition('role', $role);
            $this->list($role)->assertCanSeeTableRecords($inside)->assertCanNotSeeTableRecords($outside)->assertCountTableRecords($inside->count());
        }

        $splitRing = $this->product('connector-03-split-ring');
        $this->assertSame(['base'], $splitRing->additional_roles);
        $this->list('connector')->assertCanSeeTableRecords([$splitRing]);
        $this->list('base')->assertCanNotSeeTableRecords([$splitRing]);
    }

    public function test_names_are_sorted_a_to_z_with_numbers_by_value(): void
    {
        $this->assertOrder($this->list('connector'), [
            'connector-02-figure-8', 'connector-03-split-ring', 'connector-01-jump-ring-6mm', 'connector-01-jump-ring-10mm',
        ]);

        $names = [
            'base-01-star-ring' => 'bintang 10', 'base-02-round-spring-ring' => 'Bintang 2', 'base-03-heart-carabiner' => 'BINTANG 1',
            'base-04-lobster-clasp' => 'apel',
        ];
        foreach ($names as $id => $name) {
            $this->product($id)->update(['name_id' => $name]);
        }
        $sorted = ['base-04-lobster-clasp', 'base-03-heart-carabiner', 'base-02-round-spring-ring', 'base-01-star-ring'];

        $this->assertOrder($this->list('base'), $sorted);
        $this->assertOrder($this->list('base')->sortTable('name_id'), $sorted);
        $this->assertOrder($this->list('base')->sortTable('name_id', 'desc'), array_reverse($sorted));
        $this->list()->assertCanSeeTableRecords(array_map($this->product(...), [
            ...$sorted, 'charm-01-double-starburst', 'connector-01-jump-ring-6mm', 'connector-01-jump-ring-10mm', 'chain-02-plastic-oval',
        ]), inOrder: true);
    }

    public function test_categories_are_sorted_in_assembly_order(): void
    {
        $byCategory = [
            ['base-03-heart-carabiner', 'base-01-star-ring', 'base-02-round-spring-ring', 'base-04-lobster-clasp'],
            ['connector-02-figure-8', 'connector-03-split-ring', 'connector-01-jump-ring-6mm', 'connector-01-jump-ring-10mm'],
            ['chain-01-metal-extender-4link', 'chain-01-metal-extender-50mm', 'chain-01-metal-extender-70mm', 'chain-02-plastic-oval'],
            [
                'charm-01-double-starburst', 'charm-03-mini-star', 'charm-02-crescent-moon-star',
                ...$this->letters(),
            ],
        ];

        $this->assertOrder($this->list()->sortTable('role'), array_merge(...$byCategory));
        $this->assertOrder($this->list()->sortTable('role', 'desc'), array_merge(...array_reverse($byCategory)));
    }

    public function test_products_without_a_stock_count_are_always_last(): void
    {
        foreach (['charm-lichera-letter-k' => 0, 'charm-lichera-letter-f' => 5, 'charm-01-double-starburst' => 5, 'charm-02-crescent-moon-star' => 12] as $id => $stock) {
            $this->product($id)->update(['stock_qty' => $stock]);
        }
        $same = ['charm-01-double-starburst', 'charm-lichera-letter-f'];
        $uncounted = ['charm-03-mini-star', ...array_values(array_diff($this->letters(), ['charm-lichera-letter-f', 'charm-lichera-letter-k']))];

        $this->assertOrder($this->list('charm')->sortTable('stock_qty'), ['charm-lichera-letter-k', ...$same, 'charm-02-crescent-moon-star', ...$uncounted]);
        $this->assertOrder($this->list('charm')->sortTable('stock_qty', 'desc'), ['charm-02-crescent-moon-star', ...$same, 'charm-lichera-letter-k', ...$uncounted]);
    }

    public function test_search_and_status_filter_work_inside_a_tab(): void
    {
        $this->product('charm-03-mini-star')->update(['status' => CatalogStatus::Archived]);
        $this->product('base-04-lobster-clasp')->update(['status' => CatalogStatus::Archived]);

        // "Base Ring Bintang" matches too, but it is in another tab.
        $this->assertOrder($this->list('charm')->searchTable('bintang'), ['charm-01-double-starburst', 'charm-03-mini-star', 'charm-02-crescent-moon-star']);
        $this->assertOrder($this->list('charm')->filterTable('status', 'archived'), ['charm-03-mini-star']);
        $this->assertOrder($this->list('charm')->filterTable('status', 'active')->searchTable('bintang'), ['charm-01-double-starburst', 'charm-02-crescent-moon-star']);
        $this->assertSame(['status'], array_keys($this->list()->instance()->getTable()->getFilters()));
    }

    public function test_sorting_the_list_leaves_the_configurator_order_alone(): void
    {
        $order = fn () => CatalogProduct::orderBy('product_id')->pluck('sort_order', 'product_id')->all();
        $served = fn () => array_column($this->getJson('/api/v1/catalog/active')->assertOk()->json('data.manifest.products'), 'id');
        $before = $order();
        $this->assertSame(array_column($this->fixture()['products'], 'id'), $served());

        foreach (['name_id', 'role', 'unit_price_idr', 'stock_qty'] as $column) {
            $this->list()->sortTable($column)->sortTable($column, 'desc');
        }
        cache()->flush();

        $this->assertSame($before, $order());
        $this->assertSame(array_column($this->fixture()['products'], 'id'), $served());
    }

    public function test_the_list_and_edit_pages_open_with_product_photos(): void
    {
        $folder = sys_get_temp_dir().'/orbie-admin-photos-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $folder]);

        try {
            File::ensureDirectoryExists("$folder/produk/base-01-star-ring");
            File::put("$folder/produk/base-01-star-ring/1.webp", 'x');
            File::ensureDirectoryExists("$folder/lichera/dreamy-cloud");
            File::put("$folder/lichera/dreamy-cloud/A.webp", 'x');

            File::ensureDirectoryExists("$folder/ilustrasi");
            File::put("$folder/ilustrasi/base-02-round-spring-ring.svg", 'x');

            $list = Livewire::test(ListProducts::class)->loadTable()->assertCountTableRecords(41);
            $html = $list->html();
            $this->assertStringContainsString('foto-produk/produk/base-01-star-ring/1.webp', $html);
            $this->assertStringContainsString('foto-produk/lichera/dreamy-cloud/A.webp', $html);
            $this->assertStringContainsString('foto-produk/ilustrasi/base-02-round-spring-ring.svg', $html);
            $this->assertStringContainsString('Belum ada foto', $html);

            $edit = Livewire::test(EditProduct::class, ['record' => $this->product('base-01-star-ring')->id]);
            $editHtml = $edit->html();
            $this->assertStringContainsString('Foto produk', $editHtml);
            $this->assertStringContainsString('foto-produk/produk/base-01-star-ring/1.webp', $editHtml);
            $this->assertStringNotContainsString('Ilustrasi (belum ada foto asli)', $editHtml);

            $illustrated = Livewire::test(EditProduct::class, ['record' => $this->product('base-02-round-spring-ring')->id]);
            $this->assertStringContainsString('Ilustrasi (belum ada foto asli)', $illustrated->html());
            $this->assertStringContainsString('foto-produk/ilustrasi/base-02-round-spring-ring.svg', $illustrated->html());

            // The photo section is display-only: saving must not treat it as a field.
            $edit->call('save')->assertHasNoFormErrors();

            Livewire::test(CreateProduct::class)->assertDontSeeHtml('Foto produk');

            $colors = Livewire::test(ColorsRelationManager::class, [
                'ownerRecord' => $this->product('charm-lichera-letter-a'),
                'pageClass' => EditProduct::class,
            ])->loadTable();
            $this->assertStringContainsString('foto-produk/lichera/dreamy-cloud/A.webp', $colors->html());
            $this->assertStringContainsString('Belum ada foto', $colors->html());

            $ordinary = Livewire::test(ColorsRelationManager::class, [
                'ownerRecord' => $this->product('base-01-star-ring'),
                'pageClass' => EditProduct::class,
            ])->loadTable();
            $this->assertStringNotContainsString('foto-produk/lichera/dreamy-cloud/A.webp', $ordinary->html());
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_a_letter_row_shows_the_design_name_with_the_letter_below(): void
    {
        $folder = sys_get_temp_dir().'/orbie-admin-names-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $folder]);

        try {
            File::ensureDirectoryExists("$folder/lichera/frozen");
            File::put("$folder/lichera/frozen/A.webp", 'x');

            $list = $this->list('charm')->searchTable('LICHÉRA A');
            $html = $list->html();

            $this->assertStringContainsString('Frozen', $html);
            $this->assertStringContainsString('LICHÉRA A · charm-lichera-letter-a', $html);
            $this->assertStringContainsString('alt="Frozen, LICHÉRA A"', $html);
            $this->assertStringContainsString('Tersedia dalam 11 desain: Dreamy Cloud, Violet Allure, Frozen', $html);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_an_ordinary_row_still_shows_its_own_name(): void
    {
        $html = $this->list('charm')->searchTable('mini star')->html();

        $this->assertStringContainsString('Charm Bintang Mini', $html);
        $this->assertStringContainsString('charm-03-mini-star', $html);
    }

    public function test_renaming_a_design_in_the_colors_menu_changes_the_list_name(): void
    {
        $folder = sys_get_temp_dir().'/orbie-admin-renames-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $folder]);

        try {
            File::ensureDirectoryExists("$folder/lichera/frozen");
            File::put("$folder/lichera/frozen/A.webp", 'x');

            CatalogColor::where('color_id', 'lichera-frozen')->update(['label_id' => 'Beku Sekali']);

            $html = $this->list('charm')->searchTable('LICHÉRA A')->html();

            $this->assertStringContainsString('Beku Sekali', $html);
            $this->assertStringNotContainsString('Frozen', $html);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_searching_a_shown_design_finds_only_the_letters_showing_it(): void
    {
        $folder = sys_get_temp_dir().'/orbie-admin-search-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $folder]);

        try {
            File::ensureDirectoryExists("$folder/lichera/golden-flower");
            File::put("$folder/lichera/golden-flower/A.webp", 'x');
            File::put("$folder/lichera/golden-flower/L.webp", 'x');
            File::ensureDirectoryExists("$folder/lichera/dark-galaxy");
            File::put("$folder/lichera/dark-galaxy/G.webp", 'x');

            $shown = app(ProductPhotos::class);
            $this->assertSame('Golden Flower', $shown->shownDesign($this->product('charm-lichera-letter-a'))?->color->label_id);
            $this->assertSame('Dreamy Cloud', $shown->shownDesign($this->product('charm-lichera-letter-b'))?->color->label_id);

            $this->assertOrder($this->list('charm')->searchTable('golden flower'), [
                'charm-lichera-letter-a', 'charm-lichera-letter-l',
            ]);

            $this->assertStringNotContainsString('LICHÉRA B', $this->list('charm')->searchTable('golden')->html(), 'Searching a design it offers but does not show must not pull in letter B.');
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_searching_the_letter_and_its_id_still_finds_it(): void
    {
        // Filament splits the search per word, so "lichéra a" matches the "lichéra" part of every
        // letter and the "a" trailing part only letter A: the result must contain A, not only A.
        $list = $this->list('charm')->searchTable('lichéra a');
        $this->assertContains('charm-lichera-letter-a', $list->instance()->getTableRecords()->pluck('product_id')->all());

        $this->assertOrder($this->list('charm')->searchTable('charm-lichera-letter-a'), ['charm-lichera-letter-a']);
    }

    public function test_showing_design_names_leaves_the_manifest_identical(): void
    {
        $this->list('charm')->searchTable('lichéra a');

        $this->assertSame(
            self::canonical($this->fixture()),
            self::canonical($this->getJson('/api/v1/catalog/active')->json('data.manifest')),
        );
    }

    private function list(string $tab = 'all'): Testable
    {
        return Livewire::test(ListProducts::class)->set('activeTab', $tab)->set('tableRecordsPerPage', 50)->loadTable();
    }

    /**
     * @return list<string>
     */
    private function letters(): array
    {
        return array_map(fn (string $letter) => "charm-lichera-letter-$letter", range('a', 'z'));
    }

    /**
     * @param  list<string>  $ids  every product the list should show
     */
    private function assertOrder(Testable $list, array $ids): void
    {
        $this->assertSame($ids, $list->instance()->getTableRecords()->pluck('product_id')->all());
        $list->assertCanSeeTableRecords(array_map($this->product(...), $ids), inOrder: true)->assertCountTableRecords(count($ids));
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
