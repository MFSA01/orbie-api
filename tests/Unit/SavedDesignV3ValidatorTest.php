<?php

namespace Tests\Unit;

use App\Designs\DesignViolation;
use App\Designs\SavedDesignV3Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Tests\TestCase;

class SavedDesignV3ValidatorTest extends TestCase
{
    private const RING_10 = 'connector-01-jump-ring-10mm';

    private const RING_6 = 'connector-01-jump-ring-6mm';

    public function test_the_gold_starter_is_valid(): void
    {
        $this->assertSame([], $this->codes($this->starter()));
    }

    /** @param callable(stdClass): mixed $mutate */
    #[DataProvider('invalidStructures')]
    public function test_structure_and_identity(callable $mutate, string $expected): void
    {
        $design = $this->starter();
        $replacement = $mutate($design);

        $this->assertSame($expected, $this->codes($replacement ?? $design)[0] ?? null);
    }

    public static function invalidStructures(): array
    {
        $schema = 'DESIGN_SCHEMA_INVALID';
        $legacy = 'LEGACY_SCHEMA_NOT_SUPPORTED';
        $identity = 'CATALOG_IDENTITY_MISMATCH';

        return [
            'v1 by schemaVersion' => [fn () => (object) ['schemaVersion' => 1], $legacy],
            'v1 by designSchemaVersion' => [function ($d) {
                $d->designSchemaVersion = 1;
            }, $legacy],
            'v2' => [function ($d) {
                $d->designSchemaVersion = 2;
            }, $legacy],
            'not an object' => [fn () => [], $schema],
            'extra top-level key' => [function ($d) {
                $d->unitPriceIdr = 1;
            }, $schema],
            'missing top-level key' => [function ($d) {
                unset($d->attachments);
            }, $schema],
            'extra instance key' => [function ($d) {
                $d->instances[0]->price = 1;
            }, $schema],
            'missing instance key' => [function ($d) {
                unset($d->instances[0]->colorId);
            }, $schema],
            'extra attachment key' => [function ($d) {
                $d->attachments[0]->camera = 1;
            }, $schema],
            'missing attachment key' => [function ($d) {
                unset($d->attachments[0]->rotationOffset);
            }, $schema],
            'instances is an object' => [function ($d) {
                $d->instances = new stdClass;
            }, $schema],
            'attachments is an object' => [function ($d) {
                $d->attachments = new stdClass;
            }, $schema],
            'instance is a list' => [function ($d) {
                $d->instances[0] = ['a', 'b', 'c'];
            }, $schema],
            'empty string' => [function ($d) {
                $d->instances[1]->colorId = '';
            }, $schema],
            'numeric id' => [function ($d) {
                $d->instances[1]->id = 7;
            }, $schema],
            'null byte' => [function ($d) {
                $d->instances[1]->id = "a\0b";
            }, $schema],
            'three rotation values' => [function ($d) {
                $d->attachments[0]->rotationOffset = [0, 0, 0];
            }, $schema],
            'five rotation values' => [function ($d) {
                $d->attachments[0]->rotationOffset = [0, 0, 0, 1, 0];
            }, $schema],
            'string rotation' => [function ($d) {
                $d->attachments[0]->rotationOffset = ['0', 0, 0, 1];
            }, $schema],
            'infinite rotation' => [function ($d) {
                $d->attachments[4]->rotationOffset = json_decode('[1e999,0,0,1]');
            }, $schema],
            'version as string' => [function ($d) {
                $d->designSchemaVersion = '3';
            }, $schema],
            'version 4' => [function ($d) {
                $d->designSchemaVersion = 4;
            }, $identity],
            'starterId' => [function ($d) {
                $d->starterId = 'other';
            }, $identity],
            'fixtureVersion' => [function ($d) {
                $d->fixtureVersion = '2.0.0';
            }, $identity],
            'catalogId' => [function ($d) {
                $d->catalogId = 'other';
            }, $identity],
            'catalogVersion' => [function ($d) {
                $d->catalogVersion = '1.0.0';
            }, $identity],
            'identity outranks structure' => [function ($d) {
                $d->catalogVersion = '1.0.0';
                $d->extra = 1;
            }, $identity],
        ];
    }

    public function test_numbers_compare_like_javascript(): void
    {
        $design = $this->starter();
        $design->designSchemaVersion = 3.0;
        $design->attachments[0]->rotationOffset = [-0.0, 0.0, 0, 1.0];

        $this->assertSame([], $this->codes($design));
    }

    public function test_instance_limit(): void
    {
        $this->assertSame([], $this->codes($this->wide(32)));
        $this->assertSame(['INSTANCE_LIMIT_EXCEEDED'], $this->codes($this->wide(33)));
    }

    public function test_depth_limit_counts_from_zero_at_the_base(): void
    {
        $this->assertSame([], $this->codes($this->line(12)));
        $this->assertSame(['DEPTH_LIMIT_EXCEEDED'], $this->codes($this->line(13)));
    }

    public function test_instance_ids(): void
    {
        $duplicate = $this->starter();
        $duplicate->instances[] = clone $duplicate->instances[1];
        $this->assertContains('INSTANCE_ID_DUPLICATE', $this->codes($duplicate));

        foreach ([' ', "\u{00A0}", "\u{FEFF}\t"] as $blank) {
            $design = $this->starter();
            $design->instances[5]->id = $design->attachments[4]->childInstance = $blank;
            $this->assertSame(['INSTANCE_ID_INVALID'], $this->codes($design));
        }
    }

    public function test_products_and_colors(): void
    {
        $design = $this->starter();
        $design->instances[5]->productId = 'ghost';
        $this->assertContains('PRODUCT_NOT_FOUND', $this->codes($design));

        $design = $this->starter();
        $design->instances[5]->colorId = 'gold';
        $this->assertSame(['COLOR_NOT_ALLOWED'], $this->codes($design));
    }

    public function test_base_rules(): void
    {
        $this->assertSame([], $this->codes($this->design([['instance-base', 'connector-03-split-ring', 'gold']])));
        $this->assertSame(['BASE_INVALID'], $this->codes($this->design([['instance-base', 'charm-03-mini-star', 'silver']])));
        $this->assertContains('BASE_INVALID', $this->codes($this->design([['other', 'base-04-lobster-clasp', 'gold']])));
        $this->assertContains('BASE_INVALID', $this->codes($this->design([])));
        $this->assertContains('BASE_INVALID', $this->codes($this->design([
            ['instance-base', 'base-04-lobster-clasp', 'gold'], ['second', 'base-04-lobster-clasp', 'gold'],
        ])));
    }

    public function test_graph_shape(): void
    {
        $occupied = $this->starter();
        $occupied->attachments[2]->parentAnchor = 'outer';
        $this->assertSame(['ANCHOR_OCCUPIED'], $this->codes($occupied));

        $orphan = $this->starter();
        array_pop($orphan->attachments);
        $this->assertSame(['GRAPH_NOT_A_TREE'], $this->codes($orphan));

        $cycle = $this->design(
            [['instance-base', 'base-04-lobster-clasp', 'gold'], ['a', self::RING_10, 'gold'], ['b', self::RING_10, 'gold']],
            [['a', 'outer', 'b', 'inner'], ['b', 'outer', 'a', 'inner']],
        );
        $this->assertSame(['GRAPH_NOT_A_TREE'], array_values(array_unique($this->codes($cycle))));

        $twoParents = $this->starter();
        $twoParents->attachments[] = (object) [
            'parentInstance' => 'instance-figure-8', 'parentAnchor' => 'outer',
            'childInstance' => 'instance-split-ring', 'childAnchor' => 'inner', 'rotationOffset' => [0, 0, 0, 1],
        ];
        $this->assertContains('GRAPH_NOT_A_TREE', $this->codes($twoParents));

        $baseAsChild = $this->design(
            [['instance-base', 'connector-03-split-ring', 'gold'], ['a', self::RING_10, 'gold']],
            [['instance-base', 'lower-eye', 'a', 'inner'], ['a', 'outer', 'instance-base', 'inner']],
        );
        $this->assertContains('GRAPH_NOT_A_TREE', $this->codes($baseAsChild));
    }

    public function test_an_endless_attachment_list_is_rejected(): void
    {
        $design = $this->starter();
        $design->attachments = array_fill(0, 5000, $design->attachments[0]);

        $this->assertSame(['GRAPH_NOT_A_TREE'], $this->codes($design));
    }

    public function test_unknown_references(): void
    {
        $design = $this->starter();
        $design->attachments[4]->childInstance = 'ghost';
        $this->assertContains('INSTANCE_NOT_FOUND', $this->codes($design));

        $design = $this->starter();
        $design->attachments[4]->parentAnchor = 'ghost';
        $this->assertSame(['ANCHOR_NOT_FOUND'], $this->codes($design));
    }

    public function test_port_direction(): void
    {
        $input = $this->starter();
        $input->attachments[1]->childAnchor = 'lower-eye';
        $this->assertContains('PORT_DIRECTION_INVALID', $this->codes($input));

        $output = $this->design(
            [['instance-base', 'connector-03-split-ring', 'gold'], ['a', self::RING_10, 'gold']],
            [['instance-base', 'inner', 'a', 'inner']],
        );
        $this->assertSame(['PORT_DIRECTION_INVALID'], $this->codes($output));
    }

    public function test_a_charm_cannot_be_a_parent(): void
    {
        $design = $this->design(
            [['instance-base', 'base-04-lobster-clasp', 'gold'], ['a', 'charm-03-mini-star', 'silver'], ['b', self::RING_10, 'gold']],
            [['instance-base', 'lower-eye', 'a', 'top-bail'], ['a', 'top-bail', 'b', 'inner']],
        );
        $this->assertContains('CONNECTION_NOT_ALLOWED', $this->codes($design));
    }

    #[DataProvider('bridgePorts')]
    public function test_charms_need_a_bridge(string $productId, string $color, string $input, string $port): void
    {
        $build = fn (bool $bridged) => $this->design([
            ['instance-base', 'base-04-lobster-clasp', 'gold'],
            ['p', $productId, $color],
            ...($bridged ? [['r', self::RING_10, 'gold']] : []),
            ['x', 'charm-03-mini-star', 'silver'],
        ], [
            ['instance-base', 'lower-eye', 'p', $input],
            ...($bridged ? [['p', $port, 'r', 'inner'], ['r', 'outer', 'x', 'top-bail']] : [['p', $port, 'x', 'top-bail']]),
        ]);

        $this->assertSame(['BRIDGE_REQUIRED'], $this->codes($build(false)));
        $this->assertSame([], $this->codes($build(true)));
    }

    public static function bridgePorts(): array
    {
        return [
            ['connector-03-split-ring', 'gold', 'inner', 'lower-eye'],
            ['connector-03-split-ring', 'gold', 'inner', 'left-eye'],
            ['connector-03-split-ring', 'gold', 'inner', 'right-eye'],
            ['connector-02-figure-8', 'gold', 'inner', 'outer'],
            ['chain-01-metal-extender-50mm', 'gold', 'top-end', 'link-14'],
            ['chain-01-metal-extender-70mm', 'gold', 'top-end', 'link-19'],
            ['chain-01-metal-extender-4link', 'gold', 'top-end', 'link-04'],
            ['chain-02-plastic-oval', 'hitam', 'top-end', 'link-04-right'],
        ];
    }

    #[DataProvider('largeBridges')]
    public function test_large_bridges(string $chain, string $chainColor, string $slot, string $charm, string $visual, bool $largeRequired): void
    {
        $build = fn (string $ring) => $this->design([
            ['instance-base', 'base-04-lobster-clasp', 'gold'], ['c', $chain, $chainColor], ['r', $ring, 'gold'], ['x', $charm, $visual],
        ], [
            ['instance-base', 'lower-eye', 'c', 'top-end'], ['c', $slot, 'r', 'inner'], ['r', 'outer', 'x', 'top-bail'],
        ]);

        $this->assertSame($largeRequired ? ['LARGE_BRIDGE_REQUIRED'] : [], $this->codes($build(self::RING_6)));
        $this->assertSame([], $this->codes($build(self::RING_10)));
    }

    public static function largeBridges(): array
    {
        $k = 'charm-lichera-letter-k';

        return [
            ['chain-01-metal-extender-4link', 'gold', 'link-01', $k, 'lichera-mystic-veil', true],
            ['chain-01-metal-extender-4link', 'gold', 'link-04', $k, 'lichera-mystic-veil', false],
            ['chain-02-plastic-oval', 'hitam', 'link-03-left', $k, 'lichera-mystic-veil', true],
            ['chain-02-plastic-oval', 'hitam', 'link-03-left', $k, 'lichera-violet-allure', true],
            ['chain-02-plastic-oval', 'hitam', 'link-03-right', 'charm-lichera-letter-a', 'lichera-frozen', true],
            ['chain-02-plastic-oval', 'hitam', 'link-04-left', $k, 'lichera-mystic-veil', false],
            ['chain-01-metal-extender-50mm', 'gold', 'link-13', 'charm-lichera-letter-z', 'lichera-golden-crystal', true],
            ['chain-01-metal-extender-50mm', 'gold', 'link-14', 'charm-lichera-letter-z', 'lichera-golden-crystal', false],
            ['chain-01-metal-extender-70mm', 'gold', 'link-18', 'charm-lichera-letter-f', 'lichera-dreamy-cloud', true],
            ['chain-02-plastic-oval', 'hitam', 'link-01-left', 'charm-03-mini-star', 'silver', false],
        ];
    }

    public function test_the_small_ring_is_not_permitted_on_plastic_bases(): void
    {
        foreach (['base-01-star-ring' => 'hitam', 'base-02-round-spring-ring' => 'hitam', 'base-03-heart-carabiner' => 'hitam', 'base-04-lobster-clasp' => 'gold'] as $base => $color) {
            $design = $this->design([['instance-base', $base, $color], ['r', self::RING_6, 'gold']], [['instance-base', 'lower-eye', 'r', 'inner']]);

            $this->assertSame($base === 'base-04-lobster-clasp' ? [] : ['CHILD_NOT_PERMITTED'], $this->codes($design));
        }
    }

    public function test_option_1_allows_one_direct_resin_charm_per_large_ring(): void
    {
        $build = fn (array $second) => $this->design([
            ['instance-base', 'base-04-lobster-clasp', 'gold'], ['r', self::RING_10, 'gold'],
            ['x', 'charm-lichera-letter-o', 'lichera-dreamy-cloud'], $second,
        ], [
            ['instance-base', 'lower-eye', 'r', 'inner'], ['r', 'outer', 'x', 'top-bail'], ['r', 'outer-2', 'y', 'top-bail'],
        ]);

        $this->assertSame(['RESIN_SIBLING_LIMIT', 'RESIN_SIBLING_LIMIT'], $this->codes($build(['y', 'charm-lichera-letter-f', 'lichera-dark-galaxy'])));
        $this->assertSame(['RESIN_SIBLING_LIMIT', 'RESIN_SIBLING_LIMIT'], $this->codes($build(['y', 'charm-lichera-letter-a', 'lichera-frozen'])));
        $this->assertSame([], $this->codes($build(['y', 'charm-03-mini-star', 'silver'])));
    }

    public function test_only_charms_may_be_rotated(): void
    {
        $charm = $this->starter();
        $charm->attachments[4]->rotationOffset = [0, 0.6, 0, 0.8];
        $this->assertSame([], $this->codes($charm));

        $ring = $this->starter();
        $ring->attachments[0]->rotationOffset = [0, 0.6, 0, 0.8];
        $this->assertSame(['ROTATION_NOT_ALLOWED'], $this->codes($ring));
    }

    /** @return list<string> */
    private function codes(mixed $design): array
    {
        return array_map(fn (DesignViolation $v) => $v->code->value, $this->app->make(SavedDesignV3Validator::class)->validate($design));
    }

    private function starter(): stdClass
    {
        return json_decode(file_get_contents(base_path('docs/fixtures/real-assets-v1_starter_v3.json')));
    }

    private function design(array $instances, array $attachments = []): stdClass
    {
        $design = $this->starter();
        $design->instances = array_map(fn ($i) => (object) array_combine(['id', 'productId', 'colorId'], $i), $instances);
        $design->attachments = array_map(fn ($a) => (object) [
            'parentInstance' => $a[0], 'parentAnchor' => $a[1], 'childInstance' => $a[2], 'childAnchor' => $a[3], 'rotationOffset' => [0, 0, 0, 1],
        ], $attachments);

        return $design;
    }

    /** A single strand whose last ring sits at the given depth. */
    private function line(int $depth): stdClass
    {
        $instances = [['instance-base', 'base-04-lobster-clasp', 'gold']];
        $attachments = [];
        for ($i = 1; $i <= $depth; $i++) {
            $instances[] = ["r$i", self::RING_10, 'gold'];
            $attachments[] = $i === 1 ? ['instance-base', 'lower-eye', 'r1', 'inner'] : ['r'.($i - 1), 'outer', "r$i", 'inner'];
        }

        return $this->design($instances, $attachments);
    }

    /** Base, two 19-slot chains and rings on their slots. */
    private function wide(int $count): stdClass
    {
        $instances = [
            ['instance-base', 'connector-03-split-ring', 'gold'],
            ['c1', 'chain-01-metal-extender-70mm', 'gold'], ['c2', 'chain-01-metal-extender-70mm', 'gold'],
        ];
        $attachments = [['instance-base', 'left-eye', 'c1', 'top-end'], ['instance-base', 'right-eye', 'c2', 'top-end']];
        for ($i = 0; count($instances) < $count; $i++) {
            $instances[] = ["r$i", self::RING_10, 'gold'];
            $attachments[] = [$i < 19 ? 'c1' : 'c2', sprintf('link-%02d', $i % 19 + 1), "r$i", 'inner'];
        }

        return $this->design($instances, $attachments);
    }
}
