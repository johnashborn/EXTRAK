<?php

namespace App\Services;

/**
 * Shortens large figures for tiles ("123.5K", "₱1.23M") while the exact value stays available to callers.
 */
class CompactNumber
{
    /** Largest unit first. */
    private const UNITS = [1_000_000_000 => 'B', 1_000_000 => 'M', 1_000 => 'K'];

    /** The short form once the value reaches $threshold; below it, the full number. */
    public static function format(float|int|null $value, float|int $threshold, int $decimals, int $fullDecimals = 0): string
    {
        $value = $value ?? 0;

        if (abs($value) < $threshold) {
            return number_format($value, $fullDecimals);
        }

        $sizes = array_keys(self::UNITS);

        foreach ($sizes as $i => $size) {
            if (abs($value) < $size) {
                continue;
            }

            $short = round($value / $size, $decimals);

            // Rounding can reach 1000 of this unit; that is one of the next unit up.
            if (abs($short) >= 1000 && $i > 0) {
                $size = $sizes[$i - 1];
                $short = round($value / $size, $decimals);
            }

            return rtrim(rtrim(number_format($short, $decimals), '0'), '.').self::UNITS[$size];
        }

        return number_format($value, $fullDecimals);
    }

    public static function people(?int $value): string
    {
        return self::format($value, 100_000, 1);
    }

    public static function pesos(?float $value): string
    {
        return '₱'.self::format($value, 1_000_000, 2, 2);
    }

    public static function exactPesos(?float $value): string
    {
        return '₱'.number_format($value ?? 0, 2);
    }
}
