<?php

namespace App\Filament\Resources\Releases\Pages;

use App\Catalog\ActiveCatalog;
use App\Catalog\CatalogEditor;
use App\Catalog\FrontendContractGuard;
use App\Filament\Resources\Releases\ReleaseResource;
use App\Filament\Support\CatalogActions;
use App\Models\CatalogRelease;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageReleases extends ManageRecords
{
    protected static string $resource = ReleaseResource::class;

    protected function getHeaderActions(): array
    {
        $version = fn (string $name, string $label) => TextInput::make($name)->label($label)->required()->maxLength(30)->regex('/^\d+\.\d+\.\d+$/');

        return [
            Action::make('draft')->label('Buat draf rilis')
                ->modalDescription(function (): string {
                    ['catalogVersion' => $catalog, 'fixtureVersion' => $fixture] = FrontendContractGuard::supported();

                    return "Menyalin rilis aktif. Aplikasi web saat ini hanya menerima katalog $catalog dengan fixture $fixture.";
                })
                ->visible(fn () => CatalogRelease::where('is_active', true)->exists())
                ->schema([$version('catalog_version', 'Versi katalog'), $version('fixture_version', 'Versi fixture')])
                ->action(fn (array $data) => CatalogActions::attempt(fn (CatalogEditor $editor) => $editor->draftRelease(
                    CatalogRelease::where('is_active', true)->sole(), $data['catalog_version'], $data['fixture_version'],
                ))),
            Action::make('flush')->label('Bersihkan cache')->color('gray')
                ->action(function (ActiveCatalog $catalog): void {
                    $catalog->flush();
                    Notification::make()->success()->title('Cache dibersihkan')->body('Browser pengunjung ikut diperbarui paling lambat 5 menit lagi.')->send();
                }),
        ];
    }
}
