<?php

namespace App\Catalog;

/**
 * Accepts binary glTF 2.0 only, judged by content and never by file name or client MIME type.
 */
class GlbInspector
{
    /**
     * @return array{byte_size: int, sha256: string}
     */
    public function inspect(string $bytes): array
    {
        $size = strlen($bytes);

        if ($size > config('catalog.glb_max_bytes')) {
            throw new CatalogRuleViolation('File GLB melebihi 2 MB.');
        }
        if ($size < 20 || ! str_starts_with($bytes, 'glTF')) {
            throw new CatalogRuleViolation('File bukan GLB (glTF biner).');
        }

        ['version' => $version, 'length' => $length, 'chunk' => $chunk] = unpack('Vversion/Vlength/Vchunk', $bytes, 4);
        if ($version !== 2 || $length !== $size || $chunk > $size - 20 || substr($bytes, 16, 4) !== 'JSON') {
            throw new CatalogRuleViolation('File GLB rusak atau bukan glTF 2.0.');
        }
        if (! isset(json_decode(substr($bytes, 20, $chunk), true)['asset'])) {
            throw new CatalogRuleViolation('File GLB tidak berisi deskripsi glTF yang valid.');
        }

        return ['byte_size' => $size, 'sha256' => hash('sha256', $bytes)];
    }
}
