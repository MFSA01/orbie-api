<?php

namespace App\Thumbnails;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;

final class ThumbnailDecoder
{
    public const MAX_BYTES = 262_144;

    private const MAX_SIDE = 2048;

    /**
     * Decode a data URL or bare base64 string. The type comes from the bytes, never from the label.
     *
     * @throws ApiException
     */
    public function decode(mixed $value): Thumbnail
    {
        if (! is_string($value)) {
            throw new ApiException(ErrorCode::ThumbnailInvalid);
        }

        $base64 = preg_replace('#^data:[\w.+/-]{1,100};base64,#', '', $value, 1);

        // Refuse oversized input before spending memory on decoding it.
        if (strlen($base64) > 4 * (int) ceil(self::MAX_BYTES / 3)) {
            throw new ApiException(ErrorCode::ThumbnailTooLarge);
        }

        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '') {
            throw new ApiException(ErrorCode::ThumbnailInvalid);
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new ApiException(ErrorCode::ThumbnailTooLarge);
        }

        [$extension, $type] = match (true) {
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => ['png', IMAGETYPE_PNG],
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => ['webp', IMAGETYPE_WEBP],
            default => throw new ApiException(ErrorCode::ThumbnailInvalid),
        };

        // Reads the header only, so a decompression bomb is refused before it is unpacked.
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[2] !== $type || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > self::MAX_SIDE) {
            throw new ApiException(ErrorCode::ThumbnailInvalid);
        }

        // The header can be genuine while the rest is not, so the pixels have to decode as well.
        if (@imagecreatefromstring($bytes) === false) {
            throw new ApiException(ErrorCode::ThumbnailInvalid);
        }

        return new Thumbnail($bytes, $extension);
    }
}
