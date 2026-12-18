<?php

namespace Database\Factories;

use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Time windows are relative to the current instant (mockable with Carbon::setTestNow) and keep a
 * margin of at least 30 minutes from "now"; they do not consider the space's opening hours.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state (a confirmed future reservation).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->startOfMinute()->addHours(2);

        return [
            'space_id' => Space::factory(),
            'user_id' => User::factory(),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'status' => ReservationStatusEnum::Confirmed,
            'cancelled_at' => null,
        ];
    }

    /**
     * A cancelled reservation.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatusEnum::Cancelled,
            'cancelled_at' => now(),
        ]);
    }

    /**
     * A reservation that already ended (ended 2 hours ago).
     */
    public function past(): static
    {
        return $this->window(now()->startOfMinute()->subHours(3), now()->startOfMinute()->subHours(2));
    }

    /**
     * A reservation in progress (started 1 hour ago, ends in 1 hour).
     */
    public function ongoing(): static
    {
        return $this->window(now()->startOfMinute()->subHour(), now()->startOfMinute()->addHour());
    }

    /**
     * A reservation that has not started yet (starts in 2 hours).
     */
    public function future(): static
    {
        return $this->window(now()->startOfMinute()->addHours(2), now()->startOfMinute()->addHours(3));
    }

    /**
     * @param  CarbonInterface  $startsAt
     * @param  CarbonInterface  $endsAt
     */
    private function window($startsAt, $endsAt): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
