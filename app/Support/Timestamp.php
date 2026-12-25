<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class Timestamp
{
    /**
     * Same format as JavaScript's Date.prototype.toISOString().
     */
    public static function iso(CarbonInterface $time): string
    {
        return $time->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
