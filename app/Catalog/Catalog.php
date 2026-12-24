<?php

namespace App\Catalog;

final readonly class Catalog
{
    /**
     * @param  array{designSchemaVersion: int, starterId: string, fixtureVersion: string, catalogId: string, catalogVersion: string}  $identities
     * @param  array<string, Product>  $products  keyed by product id
     * @param  list<array{id: string, parentConnectorType: string, childConnectorType: string, allowed: bool}>  $rules
     */
    public function __construct(
        public array $identities,
        public array $products,
        public array $rules,
    ) {}

    /**
     * @param  array<string, mixed>  $manifest  in the format of docs/fixtures/real-assets-v1_manifest.json
     */
    public static function fromManifest(array $manifest): self
    {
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

        return new self(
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

    public function allowsPair(Anchor $parent, Anchor $child): bool
    {
        $ruleId = $child->connectorType === 'bail' ? 'RING_TO_BAIL' : 'RING_TO_RING';

        foreach ($this->rules as $rule) {
            if ($rule['allowed'] && $rule['id'] === $ruleId
                && $rule['parentConnectorType'] === $parent->connectorType
                && $rule['childConnectorType'] === $child->connectorType) {
                return true;
            }
        }

        return false;
    }
}
