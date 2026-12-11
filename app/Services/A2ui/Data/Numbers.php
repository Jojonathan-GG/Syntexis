<?php

namespace App\Services\A2ui\Data;

/**
 * Ingested data arrives typed loosely (CSV columns land as strings), so
 * aggregation accepts numeric strings instead of silently dropping them.
 */
final class Numbers
{
    public static function toFloatOrNull(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return trim($value) + 0;
        }

        return null;
    }
}
