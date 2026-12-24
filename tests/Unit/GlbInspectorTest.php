<?php

namespace Tests\Unit;

use App\Catalog\CatalogRuleViolation;
use App\Catalog\GlbInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\Glb;
use Tests\TestCase;

class GlbInspectorTest extends TestCase
{
    private const LIMIT = 2_097_152;

    public function test_it_measures_and_hashes_the_bytes_itself(): void
    {
        $glb = Glb::make();

        $this->assertSame(['byte_size' => strlen($glb), 'sha256' => hash('sha256', $glb)], (new GlbInspector)->inspect($glb));
    }

    public function test_exactly_two_mebibytes_are_accepted(): void
    {
        $this->assertSame(self::LIMIT, (new GlbInspector)->inspect(Glb::make(self::LIMIT))['byte_size']);
    }

    #[DataProvider('invalidFiles')]
    public function test_other_files_are_rejected(string $bytes): void
    {
        $this->expectException(CatalogRuleViolation::class);

        (new GlbInspector)->inspect($bytes);
    }

    public static function invalidFiles(): array
    {
        $glb = Glb::make();

        return [
            'empty' => [''],
            'png' => ["\x89PNG\r\n\x1a\n".str_repeat("\0", 40)],
            'text glTF' => ['{"asset":{"version":"2.0"}}'],
            'magic only' => ['glTF'],
            'version 1' => [substr_replace($glb, pack('V', 1), 4, 4)],
            'length too long' => [substr_replace($glb, pack('V', strlen($glb) + 4), 8, 4)],
            'trailing bytes' => [$glb.'<?php '],
            'first chunk is binary' => [substr_replace($glb, "BIN\0", 16, 4)],
            'chunk longer than the file' => [substr_replace($glb, pack('V', strlen($glb)), 12, 4)],
            'broken json' => [Glb::make(json: '{"asset":')],
            'json without asset' => [Glb::make(json: '{"scenes":[]}')],
            'one byte over the limit' => [Glb::make(self::LIMIT).' '],
            'one word over the limit' => [Glb::make(self::LIMIT + 4)],
        ];
    }
}
