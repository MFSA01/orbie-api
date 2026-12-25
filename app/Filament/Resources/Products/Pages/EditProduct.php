<?php

namespace App\Filament\Resources\Products\Pages;

use App\Catalog\CatalogEditor;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogProduct;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->update($record, $data));

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('replaceGlb')->label('Ganti model 3D')->modalSubmitActionLabel('Ganti')
                ->schema([
                    Select::make('path')->label('File')->required()->options($this->modelOptions(...))
                        ->default(fn (CatalogProduct $record) => $record->glb_path)
                        ->helperText('File yang dipakai beberapa produk berganti untuk semuanya.'),
                    ProductResource::modelUpload(),
                    Checkbox::make('confirmed')->accepted()
                        ->label('Ukuran, titik asal, dan titik sambung model baru sama dengan model lama')
                        ->helperText('Server tidak bisa memeriksa ini. Bila berbeda, komponen tampak bergeser di semua desain.'),
                ])
                ->action(function (array $data): void {
                    CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->replaceGlb($data['path'], $data['file']->get()));
                    Notification::make()->success()->title('Model diganti')->send();
                }),
        ];
    }

    /**
     * @return array<string, string> path => label naming every product that shares the file
     */
    private function modelOptions(CatalogProduct $record): array
    {
        $users = [];
        foreach (CatalogProduct::orderBy('sort_order')->get() as $product) {
            foreach ($product->files() as $file) {
                $users[$file['glb_path']][] = $product->name_id;
            }
        }

        $options = [];
        foreach ($record->files() as $file) {
            $options[$file['glb_path']] = basename($file['glb_path']).' — '.implode(', ', $users[$file['glb_path']]);
        }

        return $options;
    }
}
