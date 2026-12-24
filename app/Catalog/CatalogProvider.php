<?php

namespace App\Catalog;

/**
 * Source of the active catalog. Gate 3 replaces the manifest-backed binding with a database one.
 */
interface CatalogProvider
{
    public function active(): Catalog;
}
