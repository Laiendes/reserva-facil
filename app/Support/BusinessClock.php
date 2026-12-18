<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Pure time helper for the business timezone. It never touches the database.
 * Everything is derived from Carbon::now(), so Carbon::setTestNow() makes it deterministic.
 */
class BusinessClock
{
    public function timezone(): string
    {
        return config('reservafacil.timezone');
    }

    /** The current instant (UTC, as stored). */
    public function now(): Carbon
    {
        return Carbon::now()->utc();
    }

    /** The same instant expressed in the business timezone. */
    public function toLocal(DateTimeInterface|string $instant): Carbon
    {
        return Carbon::parse($instant)->setTimezone($this->timezone());
    }

    /** The same instant normalized to UTC (the storage timezone). */
    public function toUtc(DateTimeInterface|string $instant): Carbon
    {
        return Carbon::parse($instant)->utc();
    }

    /** Rounds up to the next whole minute; an instant already on a minute is kept. */
    public function ceilToMinute(DateTimeInterface|string $instant): Carbon
    {
        $value = Carbon::parse($instant);
        $floor = $value->copy()->startOfMinute();

        return $value->equalTo($floor) ? $floor : $floor->addMinute();
    }

    /** Local calendar day (Y-m-d) of an instant. */
    public function localDate(DateTimeInterface|string $instant): string
    {
        return $this->toLocal($instant)->format('Y-m-d');
    }

    /** Local time of day (H:i) of an instant. */
    public function localTime(DateTimeInterface|string $instant): string
    {
        return $this->toLocal($instant)->format('H:i');
    }

    /** Today's local calendar day (Y-m-d). */
    public function today(): string
    {
        return $this->localDate($this->now());
    }

    /**
     * Instants (UTC) delimiting the local day [00:00, 24:00) of a Y-m-d date.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dayBounds(string $localDate): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i:s', $localDate.' 00:00:00', $this->timezone());

        return [$start->copy()->utc(), $start->copy()->addDay()->utc()];
    }

    /** Instant (UTC) of a local date and H:i time. */
    public function atLocal(string $localDate, string $time): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $localDate.' '.$time, $this->timezone())->utc();
    }
}
