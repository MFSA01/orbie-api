<?php

namespace Tests;

trait Images
{
    protected static function png(int $side = 4): string
    {
        return self::encode('imagepng', $side);
    }

    protected static function webp(int $side = 4): string
    {
        return self::encode('imagewebp', $side);
    }

    /** A valid PNG padded after its end marker to an exact size. */
    protected static function pngOfSize(int $bytes): string
    {
        return str_pad(self::png(), $bytes, "\0");
    }

    private static function encode(callable $encoder, int $side): string
    {
        ob_start();
        $encoder(imagecreatetruecolor($side, $side));

        return ob_get_clean();
    }
}
