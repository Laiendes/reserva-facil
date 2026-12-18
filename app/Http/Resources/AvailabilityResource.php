<?php

namespace App\Http\Resources;

use App\Support\BusinessClock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serialization only (no queries). Wraps the array built by AvailabilityService; instants are shown
 * in the business timezone (ISO 8601, -03:00) and carry nothing about who holds each reservation.
 */
class AvailabilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $clock = app(BusinessClock::class);
        $interval = fn (array $range): array => [
            'starts_at' => $clock->toLocal($range['starts_at'])->toIso8601String(),
            'ends_at' => $clock->toLocal($range['ends_at'])->toIso8601String(),
        ];

        return [
            'space_id' => $this->resource['space']->id,
            'date' => $this->resource['date'],
            'timezone' => $this->resource['timezone'],
            'opening_time' => $this->resource['space']->opening_time,
            'closing_time' => $this->resource['space']->closing_time,
            'occupied' => array_map($interval, $this->resource['occupied']),
            'free' => array_map($interval, $this->resource['free']),
        ];
    }
}
