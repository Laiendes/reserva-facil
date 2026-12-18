<?php

namespace App\Repositories;

use App\Enums\ReservationStatusEnum;
use App\Exceptions\Domain\ReservationConflictException;
use App\Models\Reservation;
use App\Models\Space;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use LogicException;

class ReservationRepository
{
    private const OVERLAP_CONSTRAINT = 'reservations_no_overlap_exclude';

    private const EXCLUSION_VIOLATION = '23P01';

    /**
     * Creates a confirmed reservation atomically (research R2, same lock as SpaceRepository::updateUnderLock):
     * transaction -> `SELECT ... FOR UPDATE` on the space row -> the Service's guard (business rules,
     * re-evaluated under the lock; it receives null when the space does not exist and decides what
     * to throw) -> overlap query on [start, end) -> INSERT -> commit (any exception rolls back).
     * The PostgreSQL exclusion constraint is the second line of defense: its violation (SQLSTATE 23P01
     * of reservations_no_overlap_exclude) becomes the same conflict; any other database error propagates.
     *
     * @param  array{user_id: int, starts_at: CarbonInterface, ends_at: CarbonInterface}  $attributes
     * @param  Closure(?Space): void  $guard
     */
    public function createConfirmedUnderSpaceLock(int $spaceId, array $attributes, Closure $guard): Reservation
    {
        return DB::transaction(function () use ($spaceId, $attributes, $guard): Reservation {
            $space = Space::query()->whereKey($spaceId)->lockForUpdate()->first();

            $guard($space);

            if ($space === null) {
                throw new LogicException('The guard must reject a reservation for a missing space.');
            }

            if ($this->existsConfirmedOverlap($spaceId, $attributes['starts_at'], $attributes['ends_at'])) {
                throw new ReservationConflictException;
            }

            try {
                // Nested transaction = savepoint: a database error must not poison the outer transaction.
                $reservation = DB::transaction(fn (): Reservation => Reservation::query()->create([
                    'space_id' => $spaceId,
                    'user_id' => $attributes['user_id'],
                    'starts_at' => $attributes['starts_at'],
                    'ends_at' => $attributes['ends_at'],
                    'status' => ReservationStatusEnum::Confirmed,
                ]));
            } catch (QueryException $exception) {
                if ($this->isOverlapViolation($exception)) {
                    throw new ReservationConflictException;
                }

                throw $exception;
            }

            return $reservation->setRelation('space', $space);
        });
    }

    /**
     * Is there a confirmed reservation of the space overlapping [start, end)? Adjacent intervals
     * (end == other start) and cancelled reservations do not overlap.
     */
    public function existsConfirmedOverlap(int $spaceId, CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        return Reservation::query()
            ->where('space_id', $spaceId)
            ->where('status', ReservationStatusEnum::Confirmed->value)
            ->where('starts_at', '<', $this->instant($endsAt))
            ->where('ends_at', '>', $this->instant($startsAt))
            ->exists();
    }

    /**
     * Confirmed reservations of one space that intersect [windowStart, windowEnd), ordered by start.
     * Only the time range is selected: no user data ever leaves this query (US-05).
     *
     * @return Collection<int, Reservation>
     */
    public function confirmedIntersecting(int $spaceId, CarbonInterface $windowStart, CarbonInterface $windowEnd): Collection
    {
        return Reservation::query()
            ->select(['id', 'space_id', 'starts_at', 'ends_at', 'status'])
            ->where('space_id', $spaceId)
            ->where('status', ReservationStatusEnum::Confirmed->value)
            ->where('starts_at', '<', $this->instant($windowEnd))
            ->where('ends_at', '>', $this->instant($windowStart))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * One user's reservations (any status, past or future), newest start first, ties by id descending.
     * The space is eager-loaded here so serialization never queries.
     *
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginateByUser(int $userId, int $page, int $perPage): LengthAwarePaginator
    {
        return Reservation::query()
            ->with('space')
            ->where('user_id', $userId)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Cancels a reservation atomically (research R14), or returns null when it is not eligible.
     * Transaction -> `SELECT ... FOR UPDATE` of the reservation row -> ONE read of the database clock, only
     * after the lock (`ref`) -> conditional UPDATE using that same `ref` in the condition and in
     * `cancelled_at`/`updated_at`. The transaction-start clock is deliberately never used. Eligible means
     * status confirmed and starts_at strictly after `ref`. The instant travels as UTC text with
     * microseconds and offset (Query Builder bindings do not use the Model's date format).
     */
    public function cancelIfEligible(int $reservationId): ?Reservation
    {
        return DB::transaction(function () use ($reservationId): ?Reservation {
            if (Reservation::query()->whereKey($reservationId)->lockForUpdate()->value('id') === null) {
                return null;
            }

            $reference = DB::selectOne("select to_char(clock_timestamp() at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS.US') || '+00:00' as ref")->ref;

            $affected = Reservation::query()
                ->whereKey($reservationId)
                ->where('status', ReservationStatusEnum::Confirmed->value)
                ->where('starts_at', '>', $reference)
                ->update([
                    'status' => ReservationStatusEnum::Cancelled->value,
                    'cancelled_at' => $reference,
                    'updated_at' => $reference,
                ]);

            return $affected === 0 ? null : $this->findWithSpace($reservationId);
        });
    }

    /**
     * Administrative list: every reservation (any owner, status or space state) that matches the filters,
     * combined with AND. The period is the half-open UTC interval [from, to) and matches reservations that
     * intersect it (`starts_at < to AND ends_at > from`). Newest start first, ties by id descending.
     * The space and the responsible user are eager-loaded here, so serialization never queries.
     *
     * @param  array{space_id?: int, status?: string, from?: CarbonInterface, to?: CarbonInterface}  $filters
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function paginateAdmin(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        return Reservation::query()
            ->with(['space', 'user:id,name,email'])
            ->when(isset($filters['space_id']), fn ($query) => $query->where('space_id', $filters['space_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['from'], $filters['to']), fn ($query) => $query
                ->where('starts_at', '<', $this->instant($filters['to']))
                ->where('ends_at', '>', $this->instant($filters['from'])))
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function findWithSpace(int $id): ?Reservation
    {
        return Reservation::query()->with('space')->find($id);
    }

    private function isOverlapViolation(QueryException $exception): bool
    {
        return $exception->getPrevious()?->getCode() === self::EXCLUSION_VIOLATION
            && str_contains($exception->getMessage(), self::OVERLAP_CONSTRAINT);
    }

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
