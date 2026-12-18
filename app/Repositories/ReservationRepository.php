<?php

namespace App\Repositories;

use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use Carbon\CarbonInterface;

class ReservationRepository
{
    /**
     * Is there a confirmed reservation of the space that has not ended yet (future or ongoing) and
     * that would fall outside the given opening hours? Hours are local times of day (America/Fortaleza),
     * evaluated by PostgreSQL on the stored UTC instants.
     */
    public function existsConfirmedOutsideHours(int $spaceId, string $opening, string $closing, CarbonInterface $now): bool
    {
        $timezone = config('reservafacil.timezone');

        return Reservation::query()
            ->where('space_id', $spaceId)
            ->where('status', ReservationStatusEnum::Confirmed->value)
            ->where('ends_at', '>', $this->instant($now))
            ->where(function ($query) use ($timezone, $opening, $closing): void {
                $query->whereRaw('(starts_at at time zone ?)::time < ?::time', [$timezone, $opening])
                    ->orWhereRaw('(ends_at at time zone ?)::time > ?::time', [$timezone, $closing]);
            })
            ->exists();
    }

    /**
     * Query Builder bindings do not use the Model's $dateFormat: a Carbon would lose the offset and the
     * microseconds, so instants are always sent as a pre-formatted UTC string (see evidence/phase3.md).
     */
    private function instant(CarbonInterface $instant): string
    {
        return $instant->copy()->utc()->format('Y-m-d H:i:s.uP');
    }
}
