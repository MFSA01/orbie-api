<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\DesignCrudTest;

/**
 * The save flow of Gate 2A, with the catalog from PostgreSQL.
 */
class DatabaseDesignCrudTest extends DesignCrudTest
{
    use RefreshDatabase, UsesDatabaseCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useDatabaseCatalog();
    }
}
