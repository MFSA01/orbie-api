<?php

namespace Tests\Feature\Catalog;

use App\Catalog\ProductPhotos;
use App\Enums\CatalogStatus;
use App\Models\CatalogProduct;
use App\Models\CatalogProductColor;
use Illuminate\Support\Facades\File;

class ProductPhotosTest extends CatalogTestCase
{
    private string $folder;

    private ProductPhotos $photos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/orbie-photos-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $this->folder]);
        $this->photos = app(ProductPhotos::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function place(string $relative): void
    {
        File::ensureDirectoryExists(dirname("$this->folder/$relative"));
        File::put("$this->folder/$relative", 'x');
    }

    private function product(string $id): CatalogProduct
    {
        return CatalogProduct::where('product_id', $id)->sole();
    }

    public function test_an_ordinary_product_uses_its_smallest_numbered_photo(): void
    {
        $this->place('produk/base-01-star-ring/3.webp');
        $this->place('produk/base-01-star-ring/1.webp');
        $this->place('produk/base-01-star-ring/2.webp');

        $thumb = $this->photos->thumbnail($this->product('base-01-star-ring'));

        $this->assertNotNull($thumb);
        $this->assertSame('foto', $thumb->type);
        $this->assertStringEndsWith('foto-produk/produk/base-01-star-ring/1.webp', $thumb->url);

        $urls = array_map(fn ($p) => basename($p->url), $this->photos->numbered('base-01-star-ring'));
        $this->assertSame(['1.webp', '2.webp', '3.webp'], $urls);

        $gallery = $this->photos->gallery($this->product('base-01-star-ring'));
        $this->assertCount(3, $gallery);
        $this->assertSame('foto', $gallery[0]->type);
    }

    public function test_an_ordinary_product_without_photos_uses_its_illustration(): void
    {
        $this->place('ilustrasi/base-01-star-ring.svg');

        $thumb = $this->photos->thumbnail($this->product('base-01-star-ring'));

        $this->assertNotNull($thumb);
        $this->assertSame('ilustrasi', $thumb->type);
        $this->assertStringEndsWith('foto-produk/ilustrasi/base-01-star-ring.svg', $thumb->url);

        $gallery = $this->photos->gallery($this->product('base-01-star-ring'));
        $this->assertCount(1, $gallery);
        $this->assertSame('ilustrasi', $gallery[0]->type);
    }

    public function test_a_product_without_any_picture_has_no_thumbnail(): void
    {
        $this->assertNull($this->photos->thumbnail($this->product('base-01-star-ring')));
        $this->assertSame([], $this->photos->gallery($this->product('base-01-star-ring')));
    }

    public function test_a_letter_uses_its_default_design_photo(): void
    {
        $this->place('lichera/dreamy-cloud/A.webp');
        $this->place('lichera/frozen/A.webp');

        $thumb = $this->photos->thumbnail($this->product('charm-lichera-letter-a'));

        $this->assertNotNull($thumb);
        $this->assertSame('foto', $thumb->type);
        $this->assertStringEndsWith('foto-produk/lichera/dreamy-cloud/A.webp', $thumb->url);
    }

    public function test_a_letter_falls_back_to_the_first_design_alphabetically_that_has_it(): void
    {
        // Default design (dreamy-cloud) has no A photo; frozen comes before the others that do.
        $this->place('lichera/violet-allure/A.webp');
        $this->place('lichera/frozen/A.webp');

        $thumb = $this->photos->thumbnail($this->product('charm-lichera-letter-a'));

        $this->assertNotNull($thumb);
        $this->assertStringEndsWith('foto-produk/lichera/frozen/A.webp', $thumb->url);
    }

    public function test_a_letter_photo_is_found_per_design_and_blank_is_never_used(): void
    {
        $product = $this->product('charm-lichera-letter-a');
        $this->place('lichera/blank/A.webp');

        $this->assertNull($this->photos->letter($product, 'lichera-frozen'));
        $this->assertNotNull($this->photos->letter($product, 'lichera-blank'));
        $this->assertNull($this->photos->thumbnail($product));

        $this->place('lichera/frozen/A.webp');
        $photo = $this->photos->letter($product, 'lichera-frozen');

        $this->assertNotNull($photo);
        $this->assertStringEndsWith('foto-produk/lichera/frozen/A.webp', $photo->url);

        $gallery = array_map(fn ($p) => $p->url, $this->photos->gallery($product));
        $this->assertSame([asset('foto-produk/lichera/frozen/A.webp')], $gallery);
    }

    public function test_shown_design_is_the_default_when_it_has_a_photo(): void
    {
        $this->place('lichera/dreamy-cloud/A.webp');
        $this->place('lichera/frozen/A.webp');

        $shown = $this->photos->shownDesign($this->product('charm-lichera-letter-a'));

        $this->assertSame('lichera-dreamy-cloud', $shown?->color->color_id);
    }

    public function test_shown_design_falls_back_without_a_photo_on_the_default(): void
    {
        $this->place('lichera/violet-allure/A.webp');
        $this->place('lichera/frozen/A.webp');

        // Default (dreamy-cloud) has no A photo; frozen comes before the others that do.
        $shown = $this->photos->shownDesign($this->product('charm-lichera-letter-a'));

        $this->assertSame('lichera-frozen', $shown?->color->color_id);
    }

    public function test_shown_design_is_the_default_without_any_photo_and_thumbnail_stays_empty(): void
    {
        $product = $this->product('charm-lichera-letter-a');

        $shown = $this->photos->shownDesign($product);

        $this->assertSame('lichera-dreamy-cloud', $shown?->color->color_id);
        $this->assertNull($this->photos->thumbnail($product));
    }

    public function test_an_archived_design_is_skipped_for_name_and_photo(): void
    {
        CatalogProductColor::query()
            ->whereHas('color', fn ($query) => $query->where('color_id', 'lichera-dreamy-cloud'))
            ->update(['status' => CatalogStatus::Archived]);

        $this->place('lichera/dreamy-cloud/A.webp');
        $this->place('lichera/frozen/A.webp');

        $product = $this->product('charm-lichera-letter-a');
        $shown = $this->photos->shownDesign($product);

        $this->assertSame('lichera-frozen', $shown?->color->color_id);
        $this->assertStringEndsWith('foto-produk/lichera/frozen/A.webp', $this->photos->thumbnail($product)?->url);
    }

    public function test_an_ordinary_product_has_no_shown_design(): void
    {
        $this->assertNull($this->photos->shownDesign($this->product('base-01-star-ring')));
    }
}
