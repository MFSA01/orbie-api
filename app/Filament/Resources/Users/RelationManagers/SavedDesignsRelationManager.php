<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SavedDesignsRelationManager extends RelationManager
{
    protected static string $relationship = 'savedDesigns';

    protected static ?string $title = 'Desain';

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('desain')->pluralModelLabel('desain')
            ->defaultSort('last_saved_at', 'desc')
            ->columns([
                TextColumn::make('display_name')->label('Nama'),
                TextColumn::make('catalog_version_snapshot')->label('Versi katalog'),
                TextColumn::make('last_saved_at')->label('Terakhir disimpan')->dateTime('d M Y H:i')->timezone('Asia/Jakarta'),
                TextColumn::make('is_public_share')->label('Dibagikan')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Ya' : 'Tidak')->color(fn (bool $state) => $state ? 'success' : 'gray'),
            ]);
    }
}
