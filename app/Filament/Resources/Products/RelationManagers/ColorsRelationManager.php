<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Catalog\CatalogEditor;
use App\Enums\CatalogStatus;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogColor;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * @method CatalogProduct getOwnerRecord()
 */
class ColorsRelationManager extends RelationManager
{
    protected static string $relationship = 'colors';

    protected static ?string $title = 'Warna';

    public function form(Schema $schema): Schema
    {
        return $schema->components(CatalogActions::lookFields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->columns([
                TextColumn::make('color.label_id')->label('Nama'),
                TextColumn::make('color.color_id')->label('ID'),
                ColorColumn::make('hex')->label('Warna'),
                TextColumn::make('metalness'),
                TextColumn::make('roughness'),
                CatalogActions::statusColumn(),
            ])
            ->headerActions([
                // The list of colors of a published product is built into the frontend.
                Action::make('add')->label('Tambah warna')->visible(fn () => $this->getOwnerRecord()->status === CatalogStatus::Draft)
                    ->schema([
                        Select::make('catalog_color_id')->label('Warna')->required()->options(fn () => CatalogColor::orderBy('label_id')
                            ->whereNotIn('id', $this->getOwnerRecord()->colors()->reorder()->select('catalog_color_id'))->pluck('label_id', 'id')),
                        ...CatalogActions::lookFields(),
                    ])
                    ->action(fn (array $data) => CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->create(new CatalogProductColor([
                        ...$data,
                        'catalog_product_id' => $this->getOwnerRecord()->id,
                        'sort_order' => $this->getOwnerRecord()->colors()->count(),
                    ])))),
            ])
            ->recordActions([
                EditAction::make()->using(fn (CatalogProductColor $record, array $data) => CatalogActions::attempt(
                    fn (CatalogEditor $editor) => $editor->update($record, $data),
                )),
                ...CatalogActions::archiving(),
            ]);
    }
}
