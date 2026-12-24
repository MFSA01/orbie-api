<?php

namespace App\Filament\Resources\Releases;

use App\Catalog\CatalogEditor;
use App\Filament\Resources\Releases\Pages\ManageReleases;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogRelease;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReleaseResource extends Resource
{
    protected static ?string $model = CatalogRelease::class;

    protected static ?string $modelLabel = 'rilis katalog';

    protected static ?string $pluralModelLabel = 'rilis katalog';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('catalog_version')->label('Versi katalog')->description(fn (CatalogRelease $record) => $record->catalog_id),
                TextColumn::make('fixture_version')->label('Versi fixture'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('published_at')->label('Terbit')->dateTime('d M Y H:i')->timezone('Asia/Jakarta')->placeholder('Draf'),
            ])
            ->recordActions([
                Action::make('publish')->label('Terbitkan')->requiresConfirmation()
                    ->visible(fn (CatalogRelease $record) => ! $record->is_active)
                    ->action(fn (CatalogRelease $record) => CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->publish($record))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReleases::route('/')];
    }
}
