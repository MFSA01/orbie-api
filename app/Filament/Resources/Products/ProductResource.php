<?php

namespace App\Filament\Resources\Products;

use App\Catalog\Product;
use App\Catalog\ProductPhotos;
use App\Enums\CatalogStatus;
use App\Enums\FulfillmentType;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ColorsRelationManager;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\StateCasts\KeyValueStateCast;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProductResource extends Resource
{
    protected static ?string $model = CatalogProduct::class;

    protected static ?string $modelLabel = 'produk';

    protected static ?string $pluralModelLabel = 'produk';

    protected static ?string $recordTitleAttribute = 'name_id';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    /** In the order the admin lists them. */
    public const ROLES = ['base' => 'Base', 'connector' => 'Konektor', 'chain' => 'Rantai', 'charm' => 'Charm'];

    public static function form(Schema $schema): Schema
    {
        // The frontend has these values of published products built in.
        $published = fn (?CatalogProduct $record) => $record !== null && $record->status !== CatalogStatus::Draft;

        $photos = app(ProductPhotos::class);

        return $schema->components([
            // Display only: this section is never dehydrated into CatalogEditor::update.
            Section::make('Foto produk')->visibleOn('edit')->components([
                View::make('filament.product-photos')
                    ->viewData(fn (?CatalogProduct $record) => [
                        'photos' => $record === null ? [] : $photos->gallery($record),
                        'illustrationOnly' => $record !== null && ! Product::isLicheraLetter($record->product_id)
                            && $photos->numbered($record->product_id) === [] && $photos->gallery($record) !== [],
                    ]),
            ]),
            Section::make('Penjualan')->columns(2)->components([
                TextInput::make('name_id')->label('Nama (Indonesia)')->required()->maxLength(120),
                TextInput::make('name_en')->label('Nama (Inggris)')->required()->maxLength(120),
                TextInput::make('unit_price_idr')->label('Harga')->prefix('Rp')->integer()->minValue(0)->maxValue(2_147_483_647)->required()
                    ->helperText('Langsung berlaku, termasuk untuk desain yang sudah tersimpan.'),
                TextInput::make('collection')->label('Koleksi')->maxLength(60),
                TextInput::make('stock_qty')->label('Stok')->integer()->minValue(0)->maxValue(2_147_483_647)
                    ->helperText('Kosongkan bila stok tidak dihitung.'),
                Select::make('fulfillment_type')->label('Pemenuhan')->required()->default(FulfillmentType::Ready->value)
                    ->options([FulfillmentType::Ready->value => 'Siap kirim', FulfillmentType::PreorderResin->value => 'Pre-order resin']),
                TextInput::make('po_lead_time_days')->label('Lama pre-order (hari)')->integer()->minValue(0)->maxValue(365),
            ]),
            Section::make('Komponen')->columns(2)->components([
                TextInput::make('product_id')->label('ID produk')->required()->maxLength(80)->disabled($published)
                    ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->unique(ignoreRecord: true)->disabledOn('edit'),
                Select::make('role')->label('Jenis')->options(self::ROLES)->required()->disabled($published),
                Select::make('default_color_id')->label('Warna bawaan')->required()->disabled($published)
                    ->options(fn () => CatalogColor::orderBy('label_id')->pluck('label_id', 'color_id')),
                TextInput::make('material')->label('Material')->required()->maxLength(80),
                KeyValue::make('dimensions_mm')->label('Ukuran (mm)')->required()->columnSpanFull()
                    ->keyLabel('Bagian')->valueLabel('mm')->addable(fn (?CatalogProduct $record) => ! $published($record))
                    ->deletable(fn (?CatalogProduct $record) => ! $published($record))
                    ->editableKeys(fn (?CatalogProduct $record) => ! $published($record))
                    ->rule(fn () => function (string $attribute, mixed $value, callable $fail): void {
                        // The field's state is either a map or a list of rows.
                        foreach (app(KeyValueStateCast::class)->get($value) as $size) {
                            if (! is_numeric($size) || $size <= 0) {
                                $fail('Setiap ukuran harus angka lebih dari 0.');
                            }
                        }
                    })
                    ->dehydrateStateUsing(fn (?array $state) => array_map(floatval(...), $state ?? [])),
                self::modelUpload()->visibleOn('create'),
            ]),
        ]);
    }

    /** The real check happens on the server, in GlbInspector. */
    public static function modelUpload(): FileUpload
    {
        return FileUpload::make('file')->label('Model 3D (.glb, maksimal 2 MB)')->required()->storeFiles(false)
            ->maxSize(intdiv(config('catalog.glb_max_bytes'), 1024));
    }

    public static function table(Table $table): Table
    {
        $photos = app(ProductPhotos::class);

        // The design name shown for a LICHÉRA letter: the design its photo shows, else its default.
        $shownLabel = fn (CatalogProduct $record) => $photos->shownDesign($record)?->color->label_id;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('colors.color'))
            // Only for this list. The configurator keeps using sort_order.
            // Filament also adds this order behind every other column, so equal values stay sorted by name.
            ->defaultSort('name_id')
            ->paginated([25, 50])
            ->columns([
                ViewColumn::make('photo')->label('Foto')->width('4rem')
                    ->view('filament.product-photo-thumbnail', fn (CatalogProduct $record) => [
                        'photo' => $photos->thumbnail($record),
                        'alt' => Product::isLicheraLetter($record->product_id)
                            ? ($shownLabel($record) ?? (string) $record->name_id).', '.$record->name_id
                            : (string) $record->name_id,
                    ]),
                TextColumn::make('name_id')->label('Nama')
                    ->formatStateUsing(fn (string $state, CatalogProduct $record) => $shownLabel($record) ?? $state)
                    ->description(fn (CatalogProduct $record) => Product::isLicheraLetter($record->product_id)
                        ? "{$record->name_id} · {$record->product_id}"
                        : $record->product_id)
                    ->tooltip(fn (CatalogProduct $record) => Product::isLicheraLetter($record->product_id)
                        ? 'Tersedia dalam '.$record->colors->reject(fn (CatalogProductColor $entry) => $entry->isArchived())->count().' desain: '
                            .$record->colors->reject(fn (CatalogProductColor $entry) => $entry->isArchived())
                                ->map(fn (CatalogProductColor $entry) => $entry->color->label_id)->join(', ')
                        : null)
                    ->searchable(query: function (Builder $query, string $search) use ($photos): void {
                        // Escaped so a typed %, _ or \ stays literal in the ILIKE pattern.
                        $like = '%'.addcslashes($search, '\\%_').'%';
                        $shown = CatalogProduct::with('colors.color')->get()
                            ->filter(fn (CatalogProduct $record) => Product::isLicheraLetter($record->product_id)
                                && str_contains(mb_strtolower((string) $photos->shownDesign($record)?->color->label_id), mb_strtolower($search)))
                            ->pluck('product_id');

                        $query->where(fn (Builder $query) => $query
                            ->where('name_id', 'ilike', $like)
                            ->orWhere('name_en', 'ilike', $like)
                            ->orWhere('product_id', 'ilike', $like)
                            ->orWhereIn('product_id', $shown));
                    })
                    // Pads numbers to ten digits, so that 6 mm comes before 10 mm.
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(DB::raw(
                        "regexp_replace(regexp_replace(lower(name_id), '(\\d+)', '0000000000\\1', 'g'), '0*(\\d{10})', '\\1', 'g')",
                    ), $direction)),
                TextColumn::make('role')->label('Jenis')->formatStateUsing(fn (string $state) => self::ROLES[$state])
                    // Filament only passes "asc" or "desc".
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw(
                        "array_position(string_to_array(?, ','), role) $direction", [implode(',', array_keys(self::ROLES))],
                    )),
                TextColumn::make('unit_price_idr')->label('Harga')->sortable()
                    ->formatStateUsing(fn (int $state) => 'Rp '.number_format($state, 0, ',', '.')),
                TextColumn::make('stock_qty')->label('Stok')->placeholder('Tidak dihitung')
                    // Products without a stock count stay last in both directions.
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(DB::raw('stock_qty IS NULL'))->orderBy('stock_qty', $direction)),
                CatalogActions::statusColumn(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draf', 'active' => 'Aktif', 'archived' => 'Arsip']),
            ])
            ->recordActions([EditAction::make(), ...CatalogActions::archiving()]);
    }

    public static function getRelations(): array
    {
        return [ColorsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
