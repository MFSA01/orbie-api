<?php

namespace Tests\Fixtures;

/**
 * Builds small but well-formed binary glTF files.
 */
final class Glb
{
    /**
     * @param  int|null  $size  exact file size in bytes, a multiple of 4
     */
    public static function make(?int $size = null, string $json = '{"asset":{"version":"2.0"}}'): string
    {
        $json = str_pad($json, $size === null ? (int) ceil(strlen($json) / 4) * 4 : $size - 20);

        return 'glTF'.pack('VVV', 2, 20 + strlen($json), strlen($json)).'JSON'.$json;
    }
}
