<?php

namespace App\Filament\Resources\Products\Pages;

use App\Catalog\CatalogEditor;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\CatalogActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Buat draf produk';

    protected static bool $canCreateAnother = false;

    public function getSubheading(): string
    {
        return 'Draf tidak tampil di aplikasi web. Produk baru baru bisa dijual setelah aplikasi web mendukung versi katalog berikutnya.';
    }

    protected function handleRecordCreation(array $data): Model
    {
        return CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->createDraft(Arr::except($data, 'file'), $data['file']->get()));
    }
}
