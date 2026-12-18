<?php

namespace App\Support;

/**
 * Converts a numeric route segment into a positive bigint id, or null when it is out of range.
 * The range is validated on the digits, before any int conversion: casting a huge numeric string
 * would overflow (a TypeError/500) instead of simply meaning "no such resource".
 */
class RouteId
{
    private const MAX_BIGINT = '9223372036854775807';

    public static function parse(string $segment): ?int
    {
        if ($segment === '' || ! ctype_digit($segment)) {
            return null;
        }

        $digits = ltrim($segment, '0');

        if ($digits === '' || strlen($digits) > strlen(self::MAX_BIGINT)) {
            return null;
        }

        // Same length: the lexicographic order of digit strings is the numeric order.
        if (strlen($digits) === strlen(self::MAX_BIGINT) && strcmp($digits, self::MAX_BIGINT) > 0) {
            return null;
        }

        return (int) $digits;
    }
}
