<?php

namespace App\Catalog;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Public bucket for 3D models. Keys contain the file's hash, so a file is never overwritten.
 */
class GlbStore
{
    public static function key(string $catalogVersion, string $sha256): string
    {
        return "assets/v$catalogVersion/$sha256.glb";
    }

    /** Null until R2_CATALOG_URL is set; the S3 address of the bucket is not public. */
    public function url(string $key): ?string
    {
        return config('filesystems.disks.r2_catalog.url') ? $this->disk()->url($key) : null;
    }

    public function exists(string $key): bool
    {
        return $this->disk()->exists($key);
    }

    public function put(string $key, string $bytes): void
    {
        $this->disk()->put($key, $bytes, [
            'ContentType' => 'model/gltf-binary',
            'CacheControl' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('r2_catalog');
    }
}
