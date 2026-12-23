<?php

namespace App\Support;

class Bytes
{
    /**
     * Format a byte count the way drive labels do (decimal units: a "4 TB"
     * drive shows as 4 TB, not 3.6 TiB).
     */
    public static function format(int|float|null $bytes, int $precision = 1): string
    {
        $bytes = (float) $bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = 0;

        while (abs($bytes) >= 1000 && $i < count($units) - 1) {
            $bytes /= 1000;
            $i++;
        }

        return ($i === 0 ? (string) (int) $bytes : number_format($bytes, $precision)).' '.$units[$i];
    }
}
