<?php

namespace App\Http\Resources;

use App\Models\Reservation;
use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serialization only: the space relation is loaded by the Repository, so no query runs here.
 * Instants are shown in the business timezone (ISO 8601, -03:00).
 *
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $clock = app(BusinessClock::class);

        return [
            'id' => $this->id,
            'space' => ['id' => $this->space->id, 'name' => $this->space->name],
            'starts_at' => $clock->toLocal($this->starts_at)->toIso8601String(),
            'ends_at' => $clock->toLocal($this->ends_at)->toIso8601String(),
            'status' => $this->status->value,
            'created_at' => $clock->toLocal($this->created_at)->toIso8601String(),
            'cancelled_at' => $this->cancelled_at === null ? null : $clock->toLocal($this->cancelled_at)->toIso8601String(),
        ];
    }
}
