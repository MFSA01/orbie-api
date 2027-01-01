<?php

namespace App\Catalog;

use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;

/**
 * One door for product pictures in the admin. A future upload feature only changes this class.
 * Pictures are copied from the frontend by `catalog:sync-photos`; nothing here writes files.
 */
class ProductPhotos
{
    private function root(): string
    {
        return (string) config('catalog.photos_path', public_path('foto-produk'));
    }

    private function existing(string $relative): bool
    {
        return is_file($this->root().'/'.$relative);
    }

    private function foto(string $relative): ?ProductPhoto
    {
        return $this->existing($relative) ? new ProductPhoto(asset('foto-produk/'.$relative), 'foto') : null;
    }

    private function ilustrasi(string $productId): ?ProductPhoto
    {
        $relative = "ilustrasi/$productId.svg";

        return $this->existing($relative) ? new ProductPhoto(asset('foto-produk/'.$relative), 'ilustrasi') : null;
    }

    /**
     * Design name from a color id like `lichera-<design>`, or null.
     */
    public static function designOf(string $colorId): ?string
    {
        return str_starts_with($colorId, 'lichera-') ? substr($colorId, strlen('lichera-')) : null;
    }

    private static function letterOf(string $productId): ?string
    {
        return preg_match('/^charm-lichera-letter-([a-z])$/D', $productId, $m) === 1 ? strtoupper($m[1]) : null;
    }

    /**
     * Photo of one LICHÉRA letter in one design: `lichera/<design>/<LETTER>.webp`.
     */
    public function letter(CatalogProduct $product, string $colorId): ?ProductPhoto
    {
        $letter = self::letterOf($product->product_id);
        $design = self::designOf($colorId);
        if ($letter === null || $design === null) {
            return null;
        }

        return $this->foto("lichera/$design/$letter.webp");
    }

    /**
     * The design a LICHÉRA letter is shown with in the product list: the default design when it has a photo,
     * else the alphabetically first design that has one, else the default design. Archived designs are skipped.
     */
    public function shownDesign(CatalogProduct $product): ?CatalogProductColor
    {
        if (! Product::isLicheraLetter($product->product_id)) {
            return null;
        }

        $entries = $product->colors
            ->reject(fn (CatalogProductColor $entry) => $entry->isArchived())
            ->sortBy(fn (CatalogProductColor $entry) => $entry->color->color_id);
        $default = $entries->first(fn (CatalogProductColor $entry) => $entry->color->color_id === $product->default_color_id);

        return collect([$default, ...$entries])->filter()
            ->first(fn (CatalogProductColor $entry) => $this->letter($product, $entry->color->color_id) !== null) ?? $default;
    }

    /**
     * Thumbnail for the product list. Ordinary product: smallest numbered photo,
     * else illustration. LICHÉRA letter: photo of the design shownDesign() picked, else empty.
     */
    public function thumbnail(CatalogProduct $product): ?ProductPhoto
    {
        if (Product::isLicheraLetter($product->product_id)) {
            $shown = $this->shownDesign($product);

            return $shown === null ? null : $this->letter($product, $shown->color->color_id);
        }

        return $this->numbered($product->product_id)[0]
            ?? $this->ilustrasi($product->product_id);
    }

    /**
     * Every numbered photo of an ordinary product, in number order.
     *
     * @return list<ProductPhoto>
     */
    public function numbered(string $productId): array
    {
        $dir = $this->root()."/produk/$productId";
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (scandir($dir) ?: [] as $file) {
            if (preg_match('/^(\d+)\.webp$/D', $file, $m) === 1 && is_file("$dir/$file")) {
                $files[(int) $m[1]] = $file;
            }
        }
        ksort($files);

        return array_map(fn (string $file) => new ProductPhoto(asset("foto-produk/produk/$productId/$file"), 'foto'), array_values($files));
    }

    /**
     * What the edit page shows: for LICHÉRA letters one photo per design that has
     * the letter; for ordinary products every numbered photo, or the illustration alone.
     *
     * @return list<ProductPhoto>
     */
    public function gallery(CatalogProduct $product): array
    {
        if (Product::isLicheraLetter($product->product_id)) {
            $letter = self::letterOf($product->product_id);
            if ($letter === null) {
                return [];
            }

            $photos = [];
            foreach ($this->designsOf($product) as $design) {
                $photo = $this->foto("lichera/$design/$letter.webp");
                if ($photo !== null) {
                    $photos[] = $photo;
                }
            }

            return $photos;
        }

        $numbered = $this->numbered($product->product_id);
        if ($numbered !== []) {
            return $numbered;
        }

        $illustration = $this->ilustrasi($product->product_id);

        return $illustration === null ? [] : [$illustration];
    }

    /**
     * @return list<string> design names of this product's colors, A-Z
     */
    private function designsOf(CatalogProduct $product): array
    {
        return $product->colors()->get()
            ->map(fn ($entry) => self::designOf((string) $entry->color->color_id))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
