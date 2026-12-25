<?php

namespace Tests\Unit;

use App\Catalog\CatalogProvider;
use Tests\TestCase;

class ManifestCatalogProviderTest extends TestCase
{
    public function test_it_loads_the_golden_fixture(): void
    {
        $catalog = $this->app->make(CatalogProvider::class)->active();

        $this->assertCount(18, $catalog->products);
        $this->assertSame(74, array_sum(array_map(fn ($p) => count($p->anchors), $catalog->products)));
        $this->assertSame([
            'designSchemaVersion' => 3,
            'starterId' => 'bag-charm-real-asset-starter',
            'fixtureVersion' => '2.4.0',
            'catalogId' => 'real-assets-v1',
            'catalogVersion' => '1.4.0',
        ], $catalog->identities);
        $this->assertTrue($catalog->products['connector-03-split-ring']->canBeBase());
        $this->assertFalse($catalog->products['connector-02-figure-8']->canBeBase());
    }
}
