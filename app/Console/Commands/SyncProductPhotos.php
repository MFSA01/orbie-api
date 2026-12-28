<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('catalog:sync-photos {folder : Root of the frontend repository, such as ../orbie-configurator}')]
#[Description('Copy product pictures from the frontend into public/foto-produk for the admin panel')]
class SyncProductPhotos extends Command
{
    public function handle(): int
    {
        $folder = rtrim((string) $this->argument('folder'), '/\\');
        $copied = 0;

        $jobs = [
            ["$folder/src/assets/lichera", 'lichera', '*.webp'],
            ["$folder/src/assets/produk", 'produk', '*.webp'],
            ["$folder/public/image/components", 'ilustrasi', '*.svg'],
        ];

        foreach ($jobs as [$source, $target, $pattern]) {
            if (! is_dir($source)) {
                $this->error("Folder sumber tidak ditemukan: $source");

                return self::FAILURE;
            }

            $destination = config('catalog.photos_path', public_path('foto-produk'))."/$target";
            File::ensureDirectoryExists($destination);

            // LICHÉRA letters are nested per design; ordinary products per product id.
            $files = File::glob("$source/*/$pattern");
            if ($target === 'ilustrasi') {
                $files = File::glob("$source/$pattern");
            }

            foreach ($files as $file) {
                if ($target === 'ilustrasi') {
                    $copy = "$destination/".basename($file);
                } else {
                    $sub = basename(dirname($file));
                    File::ensureDirectoryExists("$destination/$sub");
                    $copy = "$destination/$sub/".basename($file);
                }
                File::copy($file, $copy);
                $copied++;
            }
        }

        $this->info("$copied file disalin ke ".config('catalog.photos_path', public_path('foto-produk')).'.');

        return self::SUCCESS;
    }
}
