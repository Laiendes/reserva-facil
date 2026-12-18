<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Pure calculation of the occupied and free intervals of one local day, with [start, end) semantics:
 * adjacent reservations do not overlap and never leave a zero-length free interval.
 * Nothing here reads the database or the clock: the caller passes the reservations and "now".
 */
class AvailabilityCalculator
{
    public function __construct(private readonly BusinessClock $businessClock) {}

    /**
     * @param  string  $date  local calendar day (Y-m-d)
     * @param  string  $openingTime  H:i, local
     * @param  string  $closingTime  H:i, local
     * @param  iterable<array{0: CarbonInterface, 1: CarbonInterface}>  $reservations  confirmed [start, end) pairs of the space
     * @param  CarbonInterface  $now  current instant; only used when $date is today
     * @return array{occupied: list<array{starts_at: CarbonInterface, ends_at: CarbonInterface}>, free: list<array{starts_at: CarbonInterface, ends_at: CarbonInterface}>}
     */
    public function calculate(string $date, string $openingTime, string $closingTime, iterable $reservations, CarbonInterface $now): array
    {
        $occupied = [];

        foreach ($reservations as [$start, $end]) {
            $occupied[] = ['starts_at' => $start, 'ends_at' => $end];
        }

        usort($occupied, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at'] ?: $a['ends_at'] <=> $b['ends_at']);

        $cursor = $this->businessClock->atLocal($date, $openingTime);
        $closing = $this->businessClock->atLocal($date, $closingTime);

        // Today: the past is not available; the first possible start is "now" rounded up to the whole minute.
        if ($date === $this->businessClock->localDate($now)) {
            $earliest = $this->businessClock->ceilToMinute($now)->utc();

            if ($earliest->greaterThan($cursor)) {
                $cursor = $earliest;
            }
        }

        $free = [];

        foreach ($occupied as $interval) {
            if ($interval['starts_at']->greaterThan($cursor)) {
                $free[] = ['starts_at' => $cursor, 'ends_at' => $interval['starts_at']->lessThan($closing) ? $interval['starts_at'] : $closing];
            }

            if ($interval['ends_at']->greaterThan($cursor)) {
                $cursor = $interval['ends_at'];
            }
        }

        if ($closing->greaterThan($cursor)) {
            $free[] = ['starts_at' => $cursor, 'ends_at' => $closing];
        }

        return ['occupied' => $occupied, 'free' => array_values(array_filter($free, fn (array $i) => $i['ends_at']->greaterThan($i['starts_at'])))];
    }
}
