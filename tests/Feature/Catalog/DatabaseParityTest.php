<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Unit\ValidatorParityTest;

/**
 * The parity corpus, judged with the catalog from PostgreSQL.
 */
class DatabaseParityTest extends ValidatorParityTest
{
    use RefreshDatabase, UsesDatabaseCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useDatabaseCatalog();
    }
}
