<?php

namespace Tests\Feature\Catalog;

use Illuminate\Support\Facades\File;

class SyncPhotosCommandTest extends CatalogTestCase
{
    private string $frontend;

    private string $destination;

    protected function setUp(): void
    {
        parent::setUp();
        $this->frontend = sys_get_temp_dir().'/orbie-frontend-'.bin2hex(random_bytes(6));
        $this->destination = sys_get_temp_dir().'/orbie-dest-'.bin2hex(random_bytes(6));
        config(['catalog.photos_path' => $this->destination]);

        foreach ([
            'src/assets/lichera/dreamy-cloud/A.webp',
            'src/assets/lichera/blank/B.webp',
            'src/assets/produk/base-01-star-ring/1.webp',
            'src/assets/produk/base-01-star-ring/2.webp',
            'public/image/components/base-01-star-ring.svg',
        ] as $relative) {
            File::ensureDirectoryExists(dirname("$this->frontend/$relative"));
            File::put("$this->frontend/$relative", "bytes-$relative");
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->frontend);
        File::deleteDirectory($this->destination);
        parent::tearDown();
    }

    public function test_it_copies_every_picture_and_reports_the_count(): void
    {
        $this->artisan('catalog:sync-photos', ['folder' => $this->frontend])
            ->expectsOutputToContain('5 file disalin')
            ->assertSuccessful();

        $this->assertFileExists("$this->destination/lichera/dreamy-cloud/A.webp");
        $this->assertFileExists("$this->destination/lichera/blank/B.webp");
        $this->assertFileExists("$this->destination/produk/base-01-star-ring/1.webp");
        $this->assertFileExists("$this->destination/produk/base-01-star-ring/2.webp");
        $this->assertFileExists("$this->destination/ilustrasi/base-01-star-ring.svg");
        $this->assertSame('bytes-public/image/components/base-01-star-ring.svg', File::get("$this->destination/ilustrasi/base-01-star-ring.svg"));
    }

    public function test_it_overwrites_the_same_files_and_keeps_everything_else(): void
    {
        $this->artisan('catalog:sync-photos', ['folder' => $this->frontend])->assertSuccessful();
        File::put("$this->destination/keep.txt", 'keep');
        File::put("$this->destination/lichera/dreamy-cloud/A.webp", 'stale');

        $this->artisan('catalog:sync-photos', ['folder' => $this->frontend])->assertSuccessful();

        $this->assertSame('bytes-src/assets/lichera/dreamy-cloud/A.webp', File::get("$this->destination/lichera/dreamy-cloud/A.webp"));
        $this->assertFileExists("$this->destination/keep.txt");
    }

    public function test_a_missing_frontend_folder_fails_with_a_clear_message(): void
    {
        $this->artisan('catalog:sync-photos', ['folder' => "$this->frontend/tidak-ada"])
            ->expectsOutputToContain('Folder sumber tidak ditemukan')
            ->assertFailed();
    }
}
