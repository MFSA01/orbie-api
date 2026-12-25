<?php

namespace App\Console\Commands;

use App\Catalog\CatalogRuleViolation;
use App\Catalog\GlbInspector;
use App\Catalog\GlbStore;
use App\Models\CatalogProduct;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('catalog:upload-assets {folder : Folder that contains assets/glb, such as public/ of the frontend repository}')]
#[Description('Upload the catalog models to the public bucket after checking their hashes')]
class UploadCatalogAssets extends Command
{
    public function handle(GlbStore $glbs, GlbInspector $inspector): int
    {
        $files = CatalogProduct::withTrashed()->get()->flatMap(fn (CatalogProduct $p) => $p->files())->unique('glb_path');
        $uploaded = $present = $failed = 0;

        foreach ($files as $file) {
            if ($glbs->exists($file['glb_r2_key'])) {
                $present++;

                continue;
            }

            $path = $this->argument('folder').'/'.$file['glb_path'];
            try {
                $bytes = is_file($path) ? file_get_contents($path) : throw new CatalogRuleViolation('File tidak ditemukan.');
                if ($inspector->inspect($bytes)['sha256'] !== $file['sha256']) {
                    throw new CatalogRuleViolation('Isi file berbeda dari katalog.');
                }
                $glbs->put($file['glb_r2_key'], $bytes);
                $uploaded++;
            } catch (CatalogRuleViolation $e) {
                $this->error("{$file['glb_path']}: {$e->getMessage()}");
                $failed++;
            }
        }

        $this->info("$uploaded diunggah, $present sudah ada, $failed gagal.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
