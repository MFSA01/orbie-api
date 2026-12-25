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
        $identity = $manifest['fixtureIdentity'];
        $products = [];

        foreach ($manifest['products'] as $product) {
            $anchors = [];
            foreach ($product['anchors'] as $anchor) {
                $anchors[$anchor['id']] = new Anchor($anchor['id'], $anchor['anchorRole'], $anchor['connectorType']);
            }

            $products[$product['id']] = new Product(
                id: $product['id'],
                role: $product['role'],
                allowedRoles: $product['allowedRoles'] ?? [],
                colorIds: array_column($product['allowedColors'], 'colorId'),
                anchors: $anchors,
            );
        }

        return new Catalog(
            identities: [
                'designSchemaVersion' => $identity['designSchemaVersion'],
                'starterId' => $identity['starterId'],
                'fixtureVersion' => $identity['fixtureVersion'],
                'catalogId' => $identity['catalogId'],
                'catalogVersion' => $identity['catalogVersion'],
            ],
            products: $products,
            rules: $manifest['digitalCompatibilityRules'],
        );
    }
}
