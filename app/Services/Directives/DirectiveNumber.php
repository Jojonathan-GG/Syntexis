<?php

namespace App\Services\Directives;

/**
 * The one place evidence numbers become the strings a user reads, so the
 * card, the template copy and the AI guard never disagree about rounding.
 */
final class DirectiveNumber
{
    public static function percent(float $fraction, int $decimals = 1): string
    {
        return number_format($fraction * 100, $decimals).'%';
    }

    public static function points(float $fraction, int $decimals = 1): string
    {
        return number_format($fraction * 100, $decimals).' pts';
    }

    public static function count(int $value): string
    {
        return number_format($value);
    }
}
