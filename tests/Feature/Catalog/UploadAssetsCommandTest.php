<?php

namespace Tests\Feature\Catalog;

use App\Models\CatalogProduct;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Glb;

class UploadAssetsCommandTest extends CatalogTestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/orbie-glb-'.bin2hex(random_bytes(6));

        // The real models live in the frontend repository, so the catalog is pointed at small stand-ins.
        $rows = [];
        foreach (CatalogProduct::all() as $product) {
            $files = [];
            foreach ($product->files() as $file) {
                $bytes = Glb::make(json: json_encode(['asset' => ['version' => '2.0', 'generator' => $file['glb_path']]]));
                File::ensureDirectoryExists(dirname("$this->folder/{$file['glb_path']}"));
                File::put("$this->folder/{$file['glb_path']}", $bytes);
                $sha256 = hash('sha256', $bytes);
                $files[$file['glb_path']] = ['glb_path' => $file['glb_path'], 'glb_r2_key' => "assets/v1.4.0/$sha256.glb", 'byte_size' => strlen($bytes), 'sha256' => $sha256];
            }
            $main = $files[$product->glb_path];
            $product->update([
                'glb_r2_key' => $main['glb_r2_key'], 'glb_byte_size' => $main['byte_size'], 'glb_sha256' => $main['sha256'],
                'variant_paths' => $product->variant_paths === null ? null : array_map(fn (array $v) => $files[$v['glb_path']], $product->variant_paths),
            ]);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_it_uploads_every_model_once_and_can_be_repeated(): void
    {
        $this->artisan('catalog:upload-assets', ['folder' => $this->folder])->expectsOutputToContain('17 diunggah, 0 sudah ada')->assertSuccessful();

        $disk = Storage::disk('r2_catalog');
        $this->assertCount(17, $disk->allFiles());
        foreach (CatalogProduct::all() as $product) {
            foreach ($product->files() as $file) {
                $this->assertSame($file['sha256'], hash('sha256', $disk->get($file['glb_r2_key'])));
            }
        }

        $this->artisan('catalog:upload-assets', ['folder' => $this->folder])->expectsOutputToContain('0 diunggah, 17 sudah ada')->assertSuccessful();
    }

    public function test_a_different_or_missing_file_is_reported_and_not_uploaded(): void
    {
        File::put("$this->folder/assets/glb/Base_01.glb", Glb::make());
        File::delete("$this->folder/assets/glb/Base_02.glb");

        $this->artisan('catalog:upload-assets', ['folder' => $this->folder])
            ->expectsOutputToContain('assets/glb/Base_01.glb')
            ->expectsOutputToContain('assets/glb/Base_02.glb')
            ->expectsOutputToContain('15 diunggah')
            ->assertFailed();

        $this->assertCount(15, Storage::disk('r2_catalog')->allFiles());
    }
}
