<?php

namespace App\Catalog;

use App\Models\CatalogProductColor;

/**
 * The frontend has one catalog version built in (docs/fixtures) and blocks the whole app when the server's catalog differs structurally.
 * Only names, prices, materials, sizes and most color looks may differ from the golden fixture.
 */
class FrontendContractGuard
{
    private const PRODUCT_TEXTS = ['nameEn', 'nameId', 'material'];

    private const COLOR_TEXTS = ['labelId', 'labelEn'];

    private const COLOR_LOOK = ['hex', 'metalness', 'roughness'];

    public function __construct(private readonly ManifestAssembler $assembler) {}

    /**
     * The versions the frontend accepts.
     *
     * @return array{catalogVersion: string, fixtureVersion: string}
     */
    public static function supported(): array
    {
        return self::golden()['fixtureIdentity'];
    }

    /**
     * @return array<string, mixed>
     */
    private static function golden(): array
    {
        return json_decode(file_get_contents(config('catalog.fixtures.manifest')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Checks the catalog as it is in the database now, including uncommitted changes.
     */
    public function check(): void
    {
        $expected = self::golden();
        $actual = $this->assembler->manifest();

        foreach (['catalogId', 'catalogVersion', 'fixtureVersion', 'starterId'] as $key) {
            if ($actual['fixtureIdentity'][$key] !== $expected['fixtureIdentity'][$key]) {
                throw new CatalogRuleViolation(sprintf(
                    'Aplikasi web hanya mendukung katalog %s (fixture %s). Rilis lain hanya bisa disimpan sebagai draf.',
                    $expected['fixtureIdentity']['catalogVersion'], $expected['fixtureIdentity']['fixtureVersion'],
                ));
            }
        }

        $this->compareProducts($expected['products'], $actual['products'], $expected['fixtureIdentity']['catalogVersion']);
        unset($expected['products'], $actual['products']);
        foreach ($expected as $block => $value) {
            $this->same($value, $actual[$block], $block);
        }

        $this->requireAvailableDefaultColors();
    }

    /**
     * @param  list<array<string, mixed>>  $expected
     * @param  list<array<string, mixed>>  $actual
     */
    private function compareProducts(array $expected, array $actual, string $version): void
    {
        $wanted = array_column($expected, 'id');
        $found = array_column($actual, 'id');
        if ($wanted !== $found) {
            $changed = [...array_diff($found, $wanted), ...array_diff($wanted, $found)] ?: array_keys(array_diff_assoc(array_flip($wanted), array_flip($found)));

            throw new CatalogRuleViolation(sprintf(
                'Aplikasi web hanya menerima %d produk katalog %s dalam urutan tetap. Berbeda: %s.', count($wanted), $version, implode(', ', $changed),
            ));
        }

        foreach ($expected as $index => $product) {
            $this->same($this->fixedPart($product, $product), $this->fixedPart($actual[$index], $product), $product['id']);
        }
    }

    /**
     * Drops the values an admin may change, after checking that they are usable.
     *
     * @param  array<string, mixed>  $product
     * @param  array<string, mixed>  $golden
     * @return array<string, mixed>
     */
    private function fixedPart(array $product, array $golden): array
    {
        $id = $product['id'];

        foreach (self::PRODUCT_TEXTS as $key) {
            $this->requireText($product[$key], "$id.$key");
            unset($product[$key]);
        }
        unset($product['unitPriceIdr']);

        foreach ($product['dimensionsMm'] as $name => $value) {
            if ((! is_int($value) && ! is_float($value)) || $value <= 0) {
                throw new CatalogRuleViolation("$id: ukuran \"$name\" harus angka lebih dari 0.");
            }
            $product['dimensionsMm'][$name] = null;
        }

        // The frontend pins the white finish of metal parts.
        $hardware = $golden['role'] === 'connector' || $id === 'base-04-lobster-clasp';
        foreach ($product['allowedColors'] as $index => $color) {
            foreach (self::COLOR_TEXTS as $key) {
                $this->requireText($color[$key], "$id.{$color['colorId']}.$key");
            }
            $free = $hardware && $color['colorId'] === 'putih' ? self::COLOR_TEXTS : [...self::COLOR_TEXTS, ...self::COLOR_LOOK];
            $product['allowedColors'][$index] = array_diff_key($color, array_flip($free));
        }

        return $product;
    }

    private function requireText(string $value, string $path): void
    {
        if (trim($value) === '') {
            throw new CatalogRuleViolation("$path tidak boleh kosong.");
        }
    }

    private function same(mixed $expected, mixed $actual, string $path): void
    {
        if (is_array($expected) && is_array($actual)) {
            foreach (array_keys($expected + $actual) as $key) {
                if (! array_key_exists($key, $expected) || ! array_key_exists($key, $actual)) {
                    $this->reject("$path.$key");
                }
                $this->same($expected[$key], $actual[$key], "$path.$key");
            }

            return;
        }

        // JSON does not tell 1 from 1.0.
        $equal = is_numeric($expected) && ! is_string($expected) && ! is_string($actual) && is_numeric($actual)
            ? (float) $expected === (float) $actual
            : $expected === $actual;

        if (! $equal) {
            $this->reject($path);
        }
    }

    private function reject(string $path): never
    {
        throw new CatalogRuleViolation("Perubahan ini membuat katalog ditolak aplikasi web ($path).");
    }

    private function requireAvailableDefaultColors(): void
    {
        foreach ($this->assembler->products() as $product) {
            $default = $product->colors->first(fn (CatalogProductColor $entry) => $entry->color->color_id === $product->default_color_id);
            if ($default?->isArchived()) {
                throw new CatalogRuleViolation("{$default->color->label_id} adalah warna bawaan $product->product_id, jadi tidak bisa diarsipkan.");
            }
        }
    }
}
