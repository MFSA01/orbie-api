<?php

namespace App\Catalog;

/**
 * The catalog managed in /admin. Archived products and colors stay valid in saved designs.
 */
final class DatabaseCatalogProvider implements CatalogProvider
{
    public function __construct(private readonly ActiveCatalog $active) {}

    public function active(): Catalog
    {
        return Catalog::fromManifest($this->active->all()['manifest']);
    }
}
