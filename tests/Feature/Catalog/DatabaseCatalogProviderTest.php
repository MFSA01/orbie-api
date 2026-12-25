<?php

namespace Tests\Feature\Catalog;

use App\Catalog\CatalogProvider;
use App\Catalog\DatabaseCatalogProvider;
use App\Catalog\ManifestCatalogProvider;
use App\Enums\CatalogStatus;
use App\Models\CatalogProduct;
use App\Models\CatalogRelease;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class DatabaseCatalogProviderTest extends CatalogTestCase
{
    public function test_it_describes_the_same_catalog_as_the_fixture(): void
    {
        $provider = $this->app->make(CatalogProvider::class);

        $this->assertInstanceOf(DatabaseCatalogProvider::class, $provider);
        $this->assertEquals((new ManifestCatalogProvider(config('catalog.fixtures.manifest')))->active(), $provider->active());
    }

    public function test_archived_products_stay_known(): void
    {
        CatalogProduct::query()->update(['status' => CatalogStatus::Archived]);

        $this->assertCount(18, $this->app->make(CatalogProvider::class)->active()->products);
    }

    public function test_without_an_active_release_saving_reports_an_unavailable_catalog(): void
    {
        CatalogRelease::query()->update(['is_active' => false]);
        Cache::flush();

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/designs', ['displayName' => 'A', 'payloadV3' => $this->starterDesign()])
            ->assertStatus(503)->assertJsonPath('error.code', 'CATALOG_UNAVAILABLE');
        $this->assertDatabaseCount('saved_designs', 0);
    }
}
