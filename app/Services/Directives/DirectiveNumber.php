<?php

namespace App\Services\Directives;

use App\Services\A2ui\Data\Numbers;

/**
 * The one place evidence numbers become the strings a user reads, so the
 * card, the template copy and the AI guard never disagree about rounding.
 */
final class DirectiveNumber
{
    private const TOLERANCE = 0.001;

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

    /**
     * Every numeric leaf in an evidence payload.
     *
     * @param  array<string, mixed>  $evidence
     * @return array<int, float>
     */
    public static function allNumbers(array $evidence): array
    {
        $numbers = [];

        array_walk_recursive($evidence, function (mixed $value) use (&$numbers): void {
            $number = Numbers::toFloatOrNull($value);

            if ($number !== null) {
                $numbers[] = (float) $number;
            }
        });

        return $numbers;
    }

    /**
     * True when every number in the text is one the evidence already holds,
     * at the value's own scale, its percentage scale, or a hundredth of it.
     *
     * @param  array<string, mixed>  $evidence
     */
    public static function appearsIn(string $text, array $evidence): bool
    {
        $candidates = self::allNumbers($evidence);
        preg_match_all('/\d[\d.,]*%?/u', $text, $matches);

        foreach ($matches[0] as $token) {
            $isPercent = str_ends_with($token, '%');
            $value = (float) str_replace(',', '', rtrim($token, '%'));

            if ($isPercent) {
                $value /= 100;
            }

            if (! self::matchesAnyScale($value, $candidates)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, float>  $candidates
     */
    private static function matchesAnyScale(float $value, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            $scales = [
                $candidate,
                $candidate * 100,
                $candidate / 100,
                // the same value written as a percentage, at the formatter's own precision
                round($candidate * 100, 1) / 100,
                round($candidate * 100, 2) / 100,
            ];

            foreach ($scales as $scale) {
                $largest = max(abs($value), abs($scale));

                if (abs($value - $scale) <= $largest * self::TOLERANCE) {
                    return true;
                }
            }
        }

        return false;
    }
}
