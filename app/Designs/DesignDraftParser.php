<?php

namespace App\Designs;

use App\Exceptions\ApiException;
use App\Support\JsString;
use App\Thumbnails\ThumbnailDecoder;
use stdClass;

final class DesignDraftParser
{
    private const NAME_LIMIT = 60;

    public function __construct(
        private readonly SavedDesignV3Validator $validator,
        private readonly ThumbnailDecoder $thumbnails,
    ) {}

    /**
     * @param  stdClass  $source  raw JSON object holding displayName, payloadV3 and thumbnailBase64
     *
     * @throws ApiException
     */
    public function parse(stdClass $source): DesignDraft
    {
        $name = $this->displayName($source->displayName ?? null);
        $payload = $source->payloadV3 ?? null;
        $this->validator->assertValid($payload);
        $thumbnail = $source->thumbnailBase64 ?? null;

        return new DesignDraft(
            displayName: $name,
            payload: $payload,
            thumbnail: $thumbnail === null ? null : $this->thumbnails->decode($thumbnail),
            thumbnailProvided: property_exists($source, 'thumbnailBase64'),
        );
    }

    private function displayName(mixed $value): string
    {
        $name = is_string($value) ? JsString::trim($value) : '';

        // U+0000 cannot be stored in PostgreSQL text.
        if ($name === '' || str_contains($name, "\0")) {
            throw ApiException::invalidField('displayName', 'Nama desain wajib diisi.');
        }
        if (mb_strlen($name) > self::NAME_LIMIT) {
            throw ApiException::invalidField('displayName', 'Nama desain maksimal 60 karakter.');
        }

        return $name;
    }
}
