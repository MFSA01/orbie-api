<?php

namespace Tests\Feature\Catalog;

use Database\Seeders\CatalogV140Seeder;
use Illuminate\Support\Facades\Storage;

trait UsesDatabaseCatalog
{
    protected function useDatabaseCatalog(): void
    {
        config(['catalog.source' => 'database', 'filesystems.disks.r2_catalog.url' => 'https://cdn.example.test']);
        Storage::fake('r2_catalog', ['url' => 'https://cdn.example.test']);
        $this->seed(CatalogV140Seeder::class);
    }
}
