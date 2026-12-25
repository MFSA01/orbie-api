<?php

namespace App\Support;

final class JsString
{
    private const WHITESPACE = '\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

    /**
     * Same result as JavaScript's String.prototype.trim(), which strips more than PHP's trim().
     */
    public static function trim(string $value): string
    {
        return preg_replace('/^['.self::WHITESPACE.']+|['.self::WHITESPACE.']+$/Du', '', $value);
    }
}
