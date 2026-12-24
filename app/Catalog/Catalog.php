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
