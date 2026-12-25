<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('Semua')];
        foreach (ProductResource::ROLES as $role => $label) {
            // Additional roles are ignored, so that every product is in exactly one tab.
            $tabs[$role] = Tab::make($label)->modifyQueryUsing(fn (Builder $query) => $query->where('role', $role));
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat draf produk')];
    }
}
