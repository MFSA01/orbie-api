<?php

namespace App\Catalog;

final class ManifestCatalogProvider implements CatalogProvider
{
    private ?Catalog $catalog = null;

    public function __construct(private readonly string $path) {}

    public function active(): Catalog
    {
        return $this->catalog ??= $this->load();
    }

    private function load(): Catalog
    {
        $manifest = json_decode(file_get_contents($this->path), true, flags: JSON_THROW_ON_ERROR);

        return Catalog::fromManifest($manifest);
    }
}
