<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Runs with the seeded catalog in PostgreSQL as the active source.
 */
abstract class CatalogTestCase extends TestCase
{
    use RefreshDatabase, UsesDatabaseCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useDatabaseCatalog();
    }

    /**
     * @return array<string, mixed>
     */
    protected function fixture(string $name = 'real-assets-v1_manifest'): array
    {
        return json_decode(file_get_contents(base_path("docs/fixtures/$name.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * What JavaScript would see: no key order in objects, no difference between 0 and 0.0.
     */
    protected static function canonical(mixed $value): mixed
    {
        if (is_int($value)) {
            return (float) $value;
        }
        if (is_array($value)) {
            $value = array_map(self::canonical(...), $value);
            if (! array_is_list($value)) {
                ksort($value);
            }
        }

        return $value;
    }
}
