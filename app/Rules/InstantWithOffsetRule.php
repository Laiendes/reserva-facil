<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ISO 8601 instant with an explicit offset (Z or ±HH:MM) and minute precision (seconds = 00),
 * e.g. 2027-01-20T10:00:00-03:00. The Service re-checks the precision (defense in depth, R3).
 */
class InstantWithOffsetRule implements ValidationRule
{
    private const PATTERN = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d+)?(Z|[+-](\d{2}):(\d{2}))$/D';

    /**
     * True when the text carries a non-zero fraction of a second, at any digit (even below the microsecond,
     * which Carbon would silently drop). Shared with the Service so both layers use the same rule.
     */
    public static function hasSignificantFraction(string $value): bool
    {
        return preg_match('/:\d{2}\.(\d+)/', $value, $parts) === 1 && trim($parts[1], '0') !== '';
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value, $parts) !== 1) {
            $fail('O campo :attribute deve ser um instante ISO 8601 com offset explícito (ex.: 2027-01-20T10:00:00-03:00).');

            return;
        }

        [, $year, $month, $day, $hour, $minute, $second] = $parts;
        $offsetHour = isset($parts[9]) ? (int) $parts[9] : 0;
        $offsetMinute = isset($parts[10]) ? (int) $parts[10] : 0;

        $validCalendar = checkdate((int) $month, (int) $day, (int) $year)
            && (int) $hour <= 23 && (int) $minute <= 59 && (int) $second <= 59
            && ($offsetHour < 14 || ($offsetHour === 14 && $offsetMinute === 0)) && $offsetMinute <= 59;

        if (! $validCalendar) {
            $fail('O campo :attribute não é uma data e hora válidas.');

            return;
        }

        if ((int) $second !== 0 || self::hasSignificantFraction($value)) {
            $fail('O campo :attribute deve ter precisão de minuto (segundos iguais a 00).');
        }
    }
}
