<?php

namespace App\Designs;

use App\Exceptions\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use stdClass;

final class RevisionToken
{
    /**
     * Read the expected revision from the body or the If-Match header.
     *
     * @throws ApiException when a token is malformed or the two sources disagree
     */
    public static function from(Request $request, stdClass $body): ?string
    {
        $header = $request->header('If-Match');
        $tokens = [];

        if (($body->revisionToken ?? null) !== null) {
            $tokens[] = $body->revisionToken;
        }
        if ($header !== null) {
            $tokens[] = preg_replace('/^"(.*)"$/D', '$1', trim($header));
        }

        foreach ($tokens as $i => $token) {
            if (! is_string($token) || ! Str::isUuid($token)) {
                throw ApiException::invalidField('revisionToken', 'revisionToken harus berupa UUID.');
            }
            $tokens[$i] = strtolower($token);
        }

        if (count(array_unique($tokens)) > 1) {
            throw ApiException::invalidField('revisionToken', 'revisionToken di body dan If-Match berbeda.');
        }

        return $tokens[0] ?? null;
    }
}
