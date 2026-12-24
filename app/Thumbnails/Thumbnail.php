<?php

namespace App\Thumbnails;

final readonly class Thumbnail
{
    /**
     * @param  'png'|'webp'  $extension
     */
    public function __construct(
        public string $bytes,
        public string $extension,
    ) {}
}
