<?php

namespace App\Services;

use App\Enums\ReservationStatusEnum;
use App\Exceptions\Domain\ReservationForbiddenException;
use App\Exceptions\Domain\ReservationNotCancellableException;
use App\Exceptions\Domain\ReservationNotFoundException;
use App\Exceptions\Domain\SpaceInactiveException;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Rules\InstantWithOffsetRule;
use App\Support\BusinessClock;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReservationService
{
    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly BusinessClock $businessClock,
    ) {}

    /**
     * Creates a confirmed reservation for the authenticated user. The owner comes only from $actor
     * (the Request rejects any user_id). All business rules run in the guard, inside the
     * Repository's transaction and after the space row lock, so they see the committed state and an
     * instant read after any wait for the lock (RN-01 to RN-06, RN-11, RN-13).
     *
     * @param  array{space_id: int, starts_at: string, ends_at: string}  $data
     */
    public function create(User $actor, array $data): Reservation
    {
        $startsAt = $this->parseInstant($data['starts_at'], 'starts_at');
        $endsAt = $this->parseInstant($data['ends_at'], 'ends_at');

        return $this->reservationRepository->createConfirmedUnderSpaceLock(
            $data['space_id'],
            ['user_id' => $actor->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt],
            function (?Space $space) use ($startsAt, $endsAt): void {
                $this->assertRules($space, $startsAt, $endsAt);
            },
        );
    }

    /**
     * The personal list: only the actor's own reservations, administrators included (CA-07.1).
     *
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function listMine(User $actor, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->reservationRepository->paginateByUser($actor->id, $page, $perPage);
    }

    /**
     * Missing reservation: 404. Someone else's: 403, for every profile (CA-07.3, CA-07.4).
     */
    public function showMine(User $actor, int $reservationId): Reservation
    {
        $reservation = $this->reservationRepository->findWithSpace($reservationId) ?? throw new ReservationNotFoundException;

        if ($reservation->user_id !== $actor->id) {
            throw new ReservationForbiddenException;
        }

        return $reservation;
    }

    /**
     * Cancels the actor's own reservation (R14). Missing: 404. Someone else's, administrators included: 403
     * (RN-08). The pre-check uses the business clock to classify the rejection (already cancelled, started
     * or past: 409; `starts_at` must be strictly after now). The definitive guarantee is the Repository's
     * conditional update with the database clock; an empty result there is the same 409 (RN-14).
     */
    public function cancel(User $actor, int $reservationId): Reservation
    {
        $reservation = $this->showMine($actor, $reservationId);

        if ($reservation->status !== ReservationStatusEnum::Confirmed || ! $reservation->starts_at->greaterThan($this->businessClock->now())) {
            throw new ReservationNotCancellableException;
        }

        return $this->reservationRepository->cancelIfEligible($reservationId) ?? throw new ReservationNotCancellableException;
    }

    /**
     * Administrative list (route restricted to administrators by middleware). The local-calendar period,
     * inclusive on both days, becomes the half-open UTC interval [start of `from`, start of the day after `to`).
     *
     * @param  array{space_id?: int, status?: string, from?: string, to?: string}  $filters  `from` and `to` are Y-m-d local days
     * @return LengthAwarePaginator<int, Reservation>
     */
    public function adminList(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $criteria = array_intersect_key($filters, ['space_id' => true, 'status' => true]);

        if (isset($filters['from'], $filters['to'])) {
            $criteria['from'] = $this->businessClock->dayBounds($filters['from'])[0];
            $criteria['to'] = $this->businessClock->dayBounds($filters['to'])[1];
        }

        return $this->reservationRepository->paginateAdmin($criteria, $page, $perPage);
    }

    private function assertRules(?Space $space, Carbon $startsAt, Carbon $endsAt): void
    {
        if ($space === null) {
            $this->reject('space_id', 'O espaço informado não existe.');
        }

        $localStart = $this->businessClock->toLocal($startsAt);
        $localEnd = $this->businessClock->toLocal($endsAt);

        if ($endsAt->lessThanOrEqualTo($startsAt)) { // RN-04
            $this->reject('ends_at', 'O fim deve ser posterior ao início.');
        }

        if ($localStart->format('Y-m-d') !== $localEnd->format('Y-m-d')) { // RN-11
            $this->reject('ends_at', 'Início e fim devem pertencer ao mesmo dia local.');
        }

        if (! $space->is_active) { // RN-02
            throw new SpaceInactiveException;
        }

        // RN-03: "now" is read after the lock was acquired, never before waiting for it.
        if ($startsAt->lessThan($this->businessClock->now())) {
            $this->reject('starts_at', 'O início não pode estar no passado.');
        }

        // RN-05: local times of day against the space's opening hours (zero-padded H:i compares as text).
        if ($localStart->format('H:i') < $space->opening_time) {
            $this->reject('starts_at', 'O início é anterior ao horário de abertura do espaço.');
        }

        if ($localEnd->format('H:i') > $space->closing_time) {
            $this->reject('ends_at', 'O fim é posterior ao horário de encerramento do espaço.');
        }
    }

    /**
     * Parses an ISO 8601 instant and enforces minute precision (defense in depth: the Request also does).
     */
    private function parseInstant(string $value, string $field): Carbon
    {
        // Carbon keeps only microseconds: a fraction below that would be dropped silently, so reject it first.
        if (InstantWithOffsetRule::hasSignificantFraction($value)) {
            $this->reject($field, 'O instante deve ter precisão de minuto (segundos iguais a 00).');
        }

        try {
            $instant = Carbon::parse($value);
        } catch (Throwable) {
            $this->reject($field, 'Instante inválido.');
        }

        if ($instant->second !== 0 || $instant->micro !== 0) {
            $this->reject($field, 'O instante deve ter precisão de minuto (segundos iguais a 00).');
        }

        return $this->businessClock->toUtc($instant);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
