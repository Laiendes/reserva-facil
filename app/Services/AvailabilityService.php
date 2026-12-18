<?php

namespace App\Services;

use App\Enums\UserRoleEnum;
use App\Exceptions\Domain\SpaceInactiveException;
use App\Exceptions\Domain\SpaceNotFoundException;
use App\Models\Space;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Repositories\SpaceRepository;
use App\Support\AvailabilityCalculator;
use App\Support\BusinessClock;
use Illuminate\Validation\ValidationException;

class AvailabilityService
{
    public function __construct(
        private readonly SpaceRepository $spaceRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly AvailabilityCalculator $calculator,
        private readonly BusinessClock $businessClock,
    ) {}

    /**
     * A snapshot of the moment, not a guarantee: creating a reservation always revalidates (CA-05.5).
     * Missing space: 404 for everyone. Inactive space: 404 for a regular user, 409 for an administrator (CA-05.4).
     * Only the time ranges of confirmed reservations are exposed, never who made them.
     *
     * @return array{space: Space, date: string, timezone: string, occupied: list<array<string, mixed>>, free: list<array<string, mixed>>}
     */
    public function availability(User $actor, int $spaceId, string $date): array
    {
        // One reference instant for the whole call: the day may have turned between the Form Request
        // validation and here, so the "not in the past" rule is checked again against this same instant.
        $now = $this->businessClock->now();

        if ($date < $this->businessClock->localDate($now)) {
            throw ValidationException::withMessages(['date' => ['A data não pode estar no passado.']]);
        }

        $space = $this->spaceRepository->findById($spaceId) ?? throw new SpaceNotFoundException;

        if (! $space->is_active) {
            throw $actor->role === UserRoleEnum::Admin ? new SpaceInactiveException : new SpaceNotFoundException;
        }

        [$dayStart, $dayEnd] = $this->businessClock->dayBounds($date);

        $ranges = $this->reservationRepository
            ->confirmedIntersecting($space->id, $dayStart, $dayEnd)
            ->map(fn ($reservation) => [$reservation->starts_at, $reservation->ends_at])
            ->all();

        $result = $this->calculator->calculate($date, $space->opening_time, $space->closing_time, $ranges, $now);

        return [
            'space' => $space,
            'date' => $date,
            'timezone' => $this->businessClock->timezone(),
            'occupied' => $result['occupied'],
            'free' => $result['free'],
        ];
    }
}
