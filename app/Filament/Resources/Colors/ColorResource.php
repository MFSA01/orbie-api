<?php

namespace App\Filament\Resources\Colors;

use App\Catalog\CatalogEditor;
use App\Filament\Resources\Colors\Pages\ManageColors;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogColor;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ColorResource extends Resource
{
    protected static ?string $model = CatalogColor::class;

    protected static ?string $modelLabel = 'warna';

    protected static ?string $pluralModelLabel = 'warna';

    protected static ?string $recordTitleAttribute = 'label_id';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('color_id')->label('ID warna')->required()->maxLength(60)->disabledOn('edit')
                ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            TextInput::make('label_id')->label('Nama (Indonesia)')->required()->maxLength(60),
            TextInput::make('label_en')->label('Nama (Inggris)')->required()->maxLength(60),
            Section::make('Nilai awal')->components(CatalogActions::lookFields('material_profile.'))
                ->description('Hanya contoh untuk warna produk baru. Tampilan yang sudah dipakai diubah di halaman produknya.'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('label_id')
            ->paginated([25, 50])
            ->columns([
                TextColumn::make('label_id')->label('Nama')->description(fn (CatalogColor $record) => $record->color_id)->searchable(['label_id', 'label_en', 'color_id']),
                TextColumn::make('label_en')->label('Nama (Inggris)'),
                ColorColumn::make('hex')->label('Nilai awal'),
                CatalogActions::statusColumn(),
            ])
            ->recordActions([
                EditAction::make()->using(fn (CatalogColor $record, array $data) => CatalogActions::attempt(
                    fn (CatalogEditor $editor) => $editor->update($record, $data),
                )),
                ...CatalogActions::archiving(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageColors::route('/')];
    }
}
