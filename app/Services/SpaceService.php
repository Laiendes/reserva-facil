<?php

namespace App\Services;

use App\Enums\UserRoleEnum;
use App\Exceptions\Domain\SpaceHoursConflictException;
use App\Exceptions\Domain\SpaceNotFoundException;
use App\Models\Space;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Repositories\SpaceRepository;
use App\Support\BusinessClock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SpaceService
{
    public function __construct(
        private readonly SpaceRepository $spaceRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly BusinessClock $businessClock,
    ) {}

    /**
     * Visibility depends on the profile: administrators see every space, regular users only active ones (CA-04.1).
     *
     * @return Collection<int, Space>
     */
    public function list(User $actor): Collection
    {
        return $actor->role === UserRoleEnum::Admin
            ? $this->spaceRepository->listAll()
            : $this->spaceRepository->listActive();
    }

    /**
     * A missing space, or an inactive one for a regular user, is the same 404 (CA-04.2, RN-12).
     */
    public function show(User $actor, int $spaceId): Space
    {
        $space = $this->spaceRepository->findById($spaceId);

        if ($space === null || (! $space->is_active && $actor->role !== UserRoleEnum::Admin)) {
            throw new SpaceNotFoundException;
        }

        return $space;
    }

    /**
     * @param  array{name: string, description?: ?string, capacity: int, opening_time: string, closing_time: string}  $data
     */
    public function create(array $data): Space
    {
        return $this->spaceRepository->create($data);
    }

    /**
     * Partial update. The rules run as a guard inside the Repository's transaction, after the row lock
     * is held, so they are evaluated against the current committed state (RN-05, CA-03.6).
     * Deactivating only changes is_active: existing reservations are never touched (RN-02, CA-03.5).
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(int $spaceId, array $changes): Space
    {
        return $this->spaceRepository->updateUnderLock($spaceId, $changes, function (Space $locked) use ($spaceId, $changes): void {
            if (! array_key_exists('opening_time', $changes) && ! array_key_exists('closing_time', $changes)) {
                return;
            }

            $opening = $changes['opening_time'] ?? $locked->opening_time;
            $closing = $changes['closing_time'] ?? $locked->closing_time;

            if ($opening >= $closing) {
                throw ValidationException::withMessages(['closing_time' => [__('validation.after', ['attribute' => 'closing time', 'date' => 'opening time'])]]);
            }

            if ($opening === $locked->opening_time && $closing === $locked->closing_time) {
                return;
            }

            // "now" is read after the lock, from the BusinessClock (mockable in tests).
            if ($this->reservationRepository->existsConfirmedOutsideHours($spaceId, $opening, $closing, $this->businessClock->now())) {
                throw new SpaceHoursConflictException;
            }
        });
    }
}
