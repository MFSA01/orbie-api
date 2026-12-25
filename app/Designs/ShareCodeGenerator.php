<?php

namespace App\Designs;

class ShareCodeGenerator
{
    /** No 0/o, 1/l/i: codes may be read aloud or typed. */
    private const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    /**
     * About 59 random bits, so public designs cannot be found by guessing.
     */
    public function generate(): string
    {
        $code = 'orb-';
        for ($i = 0; $i < 12; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
