<?php

namespace App\Designs;

use App\Catalog\Catalog;
use App\Catalog\CatalogProvider;
use App\Catalog\Product;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Support\JsString;
use stdClass;

/**
 * Accepts exactly the designs that restoreSavedDesignV3() in orbie-configurator accepts.
 *
 * The payload must come from json_decode() without the associative flag, so that
 * JSON objects (stdClass) stay distinguishable from JSON lists (array).
 */
final class SavedDesignV3Validator
{
    public const MAX_INSTANCES = 32;

    public const MAX_DEPTH = 12;

    private const ROOT = 'instance-base';

    private const DESIGN_KEYS = ['designSchemaVersion', 'starterId', 'fixtureVersion', 'catalogId', 'catalogVersion', 'instances', 'attachments'];

    private const INSTANCE_KEYS = ['id', 'productId', 'colorId'];

    private const ATTACHMENT_KEYS = ['parentInstance', 'parentAnchor', 'childInstance', 'childAnchor', 'rotationOffset'];

    private const MAX_REPORTED = 50;

    /** @var list<DesignViolation> */
    private array $violations = [];

    public function __construct(private readonly CatalogProvider $catalogs) {}

    /**
     * @throws ApiException when the design breaks at least one rule
     */
    public function assertValid(mixed $payload): void
    {
        $violations = $this->validate($payload);

        if ($violations !== []) {
            throw new ApiException($violations[0]->code, [
                'violations' => array_map(fn (DesignViolation $v) => $v->toArray(), array_slice($violations, 0, self::MAX_REPORTED)),
            ]);
        }
    }

    /**
     * @return list<DesignViolation> empty when valid; the first entry is the primary reason
     */
    public function validate(mixed $payload): array
    {
        $this->violations = [];
        $catalog = $this->catalogs->active();

        if (! $payload instanceof stdClass) {
            $this->add(ErrorCode::DesignSchemaInvalid, '$');

            return $this->violations;
        }

        if ($this->isLegacy($payload)) {
            return $this->violations;
        }

        // An identity mismatch outranks a structural problem, as in the frontend.
        $this->checkIdentities($payload, $catalog);
        $this->checkStructure($payload);
        if ($this->violations !== []) {
            return $this->violations;
        }

        if (count($payload->instances) > self::MAX_INSTANCES) {
            $this->add(ErrorCode::InstanceLimitExceeded, '$.instances');

            return $this->violations;
        }

        $this->checkGraph($payload, $catalog);

        return $this->violations;
    }

    private function add(ErrorCode $code, string $path): void
    {
        $this->violations[] = new DesignViolation($code, $path);
    }

    private function isLegacy(stdClass $payload): bool
    {
        if ($this->isNumber($payload->schemaVersion ?? null) && $payload->schemaVersion == 1) {
            $this->add(ErrorCode::LegacySchemaNotSupported, '$.schemaVersion');

            return true;
        }

        $version = $payload->designSchemaVersion ?? null;
        if ($this->isNumber($version) && ($version == 1 || $version == 2)) {
            $this->add(ErrorCode::LegacySchemaNotSupported, '$.designSchemaVersion');

            return true;
        }

        return false;
    }

    private function checkIdentities(stdClass $payload, Catalog $catalog): void
    {
        foreach ($catalog->identities as $field => $expected) {
            $actual = $payload->{$field} ?? null;

            if (is_int($expected)) {
                $wellTyped = $this->isNumber($actual);
                $matches = $wellTyped && $actual == $expected; // 3.0 equals 3 in JavaScript
            } else {
                $wellTyped = is_string($actual) && $actual !== '';
                $matches = $actual === $expected;
            }

            if (! $matches) {
                $this->add($wellTyped ? ErrorCode::CatalogIdentityMismatch : ErrorCode::DesignSchemaInvalid, '$.'.$field);
            }
        }

        usort($this->violations, fn (DesignViolation $a, DesignViolation $b) => ($a->code === ErrorCode::DesignSchemaInvalid) <=> ($b->code === ErrorCode::DesignSchemaInvalid));
    }

    private function checkStructure(stdClass $payload): void
    {
        $this->checkKeys($payload, self::DESIGN_KEYS, '$');

        foreach (['instances', 'attachments'] as $field) {
            if (! is_array($payload->{$field} ?? null)) {
                $this->add(ErrorCode::DesignSchemaInvalid, '$.'.$field);

                continue;
            }

            foreach ($payload->{$field} as $index => $entry) {
                $path = '$.'.$field.'['.$index.']';

                if (! $entry instanceof stdClass) {
                    $this->add(ErrorCode::DesignSchemaInvalid, $path);
                } elseif ($field === 'instances') {
                    $this->checkKeys($entry, self::INSTANCE_KEYS, $path);
                    $this->checkStrings($entry, self::INSTANCE_KEYS, $path);
                } else {
                    $this->checkKeys($entry, self::ATTACHMENT_KEYS, $path);
                    $this->checkStrings($entry, array_slice(self::ATTACHMENT_KEYS, 0, 4), $path);
                    $this->checkRotation($entry->rotationOffset ?? null, $path.'.rotationOffset');
                }
            }
        }
    }

    /**
     * @param  list<string>  $expected
     */
    private function checkKeys(stdClass $value, array $expected, string $path): void
    {
        $keys = array_map(strval(...), array_keys(get_object_vars($value)));

        if (array_diff($expected, $keys) !== [] || array_diff($keys, $expected) !== []) {
            $this->add(ErrorCode::DesignSchemaInvalid, $path);
        }
    }

    /**
     * @param  list<string>  $fields
     */
    private function checkStrings(stdClass $value, array $fields, string $path): void
    {
        foreach ($fields as $field) {
            $text = $value->{$field} ?? null;

            // PostgreSQL jsonb cannot store U+0000, so it is rejected here rather than failing on insert.
            if (! is_string($text) || $text === '' || str_contains($text, "\0")) {
                $this->add(ErrorCode::DesignSchemaInvalid, $path.'.'.$field);
            }
        }
    }

    private function checkRotation(mixed $rotation, string $path): void
    {
        if (! is_array($rotation) || count($rotation) !== 4 || array_filter($rotation, $this->isNumber(...)) !== $rotation) {
            $this->add(ErrorCode::DesignSchemaInvalid, $path);
        }
    }

    private function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private function checkGraph(stdClass $design, Catalog $catalog): void
    {
        /** @var array<string, Product> $products */
        $products = [];
        $colors = [];
        $ids = [];

        foreach ($design->instances as $index => $instance) {
            $path = '$.instances['.$index.']';
            $id = $instance->id;

            if (JsString::trim($id) === '') {
                $this->add(ErrorCode::InstanceIdInvalid, $path.'.id');
            }
            if (isset($ids[$id])) {
                $this->add(ErrorCode::InstanceIdDuplicate, $path.'.id');
            }
            $ids[$id] = $path;

            $product = $catalog->products[$instance->productId] ?? null;
            if ($product === null) {
                $this->add(ErrorCode::ProductNotFound, $path.'.productId');

                continue;
            }

            $products[$id] = $product;
            $colors[$id] = $instance->colorId;

            if (! in_array($instance->colorId, $product->colorIds, true)) {
                $this->add(ErrorCode::ColorNotAllowed, $path.'.colorId');
            }
            if ($id === self::ROOT ? ! $product->canBeBase() : $product->role === 'base') {
                $this->add(ErrorCode::BaseInvalid, $path);
            }
        }

        if (! isset($ids[self::ROOT])) {
            $this->add(ErrorCode::BaseInvalid, '$.instances');
        }

        // A tree of at most 32 instances has at most 31 edges, so far longer lists are not worth walking.
        if (count($design->attachments) > 2 * self::MAX_INSTANCES) {
            $this->add(ErrorCode::GraphNotATree, '$.attachments');

            return;
        }

        $this->checkAttachments($design, $catalog, $products, $colors);
        $this->checkReachability($design, $ids);
    }

    /**
     * @param  array<string, Product>  $products
     * @param  array<string, string>  $colors
     */
    private function checkAttachments(stdClass $design, Catalog $catalog, array $products, array $colors): void
    {
        $occupied = [];
        $incoming = [];
        $edgeByChild = [];
        $childByPort = [];
        foreach ($design->attachments as $edge) {
            $edgeByChild[$edge->childInstance] = $edge;
            $childByPort[$edge->parentInstance][$edge->parentAnchor] ??= $edge->childInstance;
        }

        foreach ($design->attachments as $index => $edge) {
            $path = '$.attachments['.$index.']';

            foreach ([[$edge->parentInstance, $edge->parentAnchor], [$edge->childInstance, $edge->childAnchor]] as [$id, $port]) {
                if (isset($occupied[$id][$port])) {
                    $this->add(ErrorCode::AnchorOccupied, $path);
                }
                $occupied[$id][$port] = true;
            }

            if (isset($incoming[$edge->childInstance]) || $edge->childInstance === self::ROOT) {
                $this->add(ErrorCode::GraphNotATree, $path);
            }
            $incoming[$edge->childInstance] = true;

            $parent = $products[$edge->parentInstance] ?? null;
            $child = $products[$edge->childInstance] ?? null;
            if ($parent === null || $child === null) {
                $this->add(ErrorCode::InstanceNotFound, $path);

                continue;
            }

            $from = $parent->anchors[$edge->parentAnchor] ?? null;
            $to = $child->anchors[$edge->childAnchor] ?? null;
            if ($from === null || $to === null) {
                $this->add(ErrorCode::AnchorNotFound, $path);

                continue;
            }

            if (! BridgeRules::isOutput($parent, $from) || $child->inputAnchor() !== $to) {
                $this->add(ErrorCode::PortDirectionInvalid, $path);
            }

            if ($this->hasResinSibling($edge, $parent, $child, $products, $childByPort)) {
                $this->add(ErrorCode::ResinSiblingLimit, $path);
            }

            // A 6 mm ring may be too short for the resin it carries, depending on where the ring itself hangs.
            $bridgeEdge = $edgeByChild[$edge->parentInstance] ?? null;
            $grandparent = $bridgeEdge === null ? null : ($products[$bridgeEdge->parentInstance] ?? null);
            if ($parent->id === BridgeRules::SMALL_RING && $grandparent !== null
                && BridgeRules::requiresLargeBridge($grandparent->id, $bridgeEdge->parentAnchor, $child->id, $colors[$edge->childInstance])) {
                $this->add(ErrorCode::LargeBridgeRequired, $path);
            }
            if (! BridgeRules::permitsChild($parent, $child)) {
                $this->add(ErrorCode::ChildNotPermitted, $path);
            }
            if (BridgeRules::requiresBridge($parent, $from, $child)) {
                $this->add(ErrorCode::BridgeRequired, $path);
            }
            if (! $catalog->allowsPair($from, $to)) {
                $this->add(ErrorCode::ConnectionNotAllowed, $path);
            }

            if ($child->role !== 'charm' && array_map(floatval(...), $edge->rotationOffset) !== [0.0, 0.0, 0.0, 1.0]) {
                $this->add(ErrorCode::RotationNotAllowed, $path.'.rotationOffset');
            }
        }
    }

    /**
     * CR-STUDIO-01 option 1: one direct resin charm per 10 mm ring, across outer and outer-2.
     *
     * @param  array<string, Product>  $products
     * @param  array<string, array<string, string>>  $childByPort
     */
    private function hasResinSibling(stdClass $edge, Product $parent, Product $child, array $products, array $childByPort): bool
    {
        if ($parent->id !== BridgeRules::LARGE_RING || ! BridgeRules::isResin($child->id)) {
            return false;
        }

        $siblingPort = ['outer' => 'outer-2', 'outer-2' => 'outer'][$edge->parentAnchor] ?? null;
        $sibling = $siblingPort === null ? null : ($childByPort[$edge->parentInstance][$siblingPort] ?? null);

        return $sibling !== null && isset($products[$sibling]) && BridgeRules::isResin($products[$sibling]->id);
    }

    /**
     * @param  array<string, string>  $ids  instance id => path
     */
    private function checkReachability(stdClass $design, array $ids): void
    {
        $children = [];
        foreach ($design->attachments as $edge) {
            $children[$edge->parentInstance][] = $edge->childInstance;
        }

        $depths = [self::ROOT => 0];
        $queue = [self::ROOT];
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($children[$queue[$i]] ?? [] as $child) {
                if (! isset($depths[$child])) {
                    $depths[$child] = $depths[$queue[$i]] + 1;
                    $queue[] = $child;
                }
            }
        }

        foreach ($ids as $id => $path) {
            if (! isset($depths[$id])) {
                $this->add(ErrorCode::GraphNotATree, $path);
            } elseif ($depths[$id] > self::MAX_DEPTH) {
                $this->add(ErrorCode::DepthLimitExceeded, $path);
            }
        }
    }
}
