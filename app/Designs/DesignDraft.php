<?php

namespace App\Designs;

use App\Thumbnails\Thumbnail;
use stdClass;

/**
 * Validated input of a save.
 */
final readonly class DesignDraft
{
    public function __construct(
        public string $displayName,
        public stdClass $payload,
        public ?Thumbnail $thumbnail,
        /** False when the client did not mention the thumbnail, which keeps the current one on update. */
        public bool $thumbnailProvided,
    ) {}
}
