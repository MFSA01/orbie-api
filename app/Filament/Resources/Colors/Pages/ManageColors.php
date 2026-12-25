<?php

namespace App\Filament\Resources\Colors\Pages;

use App\Catalog\CatalogEditor;
use App\Filament\Resources\Colors\ColorResource;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogColor;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageColors extends ManageRecords
{
    protected static string $resource = ColorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->createAnother(false)
                ->using(fn (array $data) => CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->create(new CatalogColor($data)))),
        ];
    }
}
