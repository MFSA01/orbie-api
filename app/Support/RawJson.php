<?php

namespace App\Support;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Http\Request;
use stdClass;

/**
 * Reads the request body as sent. $request->input() is not used for designs, because Laravel's
 * TrimStrings and ConvertEmptyStringsToNull rewrite it and it cannot tell {} from [].
 */
final class RawJson
{
    public const SAVE_LIMIT = 512 * 1024;

    public const IMPORT_LIMIT = 2560 * 1024;

    /**
     * @throws ApiException
     */
    public static function body(Request $request, int $maxBytes = self::SAVE_LIMIT): stdClass
    {
        $content = $request->getContent();

        if (strlen($content) > $maxBytes) {
            throw new ApiException(ErrorCode::PayloadTooLarge);
        }

        $body = json_decode($content, false, 32);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ApiException(ErrorCode::InvalidJson);
        }
        if (! $body instanceof stdClass) {
            throw ApiException::invalidField('body', 'Body harus berupa objek JSON.');
        }

        return $body;
    }

    /**
     * Same as body(), for endpoints where the body is optional.
     */
    public static function optionalBody(Request $request): stdClass
    {
        return in_array(trim($request->getContent()), ['', '[]'], true) ? new stdClass : self::body($request);
    }
}
