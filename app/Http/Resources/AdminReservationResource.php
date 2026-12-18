<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * The reservation fields plus the responsible user (id, name, email only: never the password, hash or tokens).
 * Serialization only: the Repository eager-loads `space` and `user`.
 */
class AdminReservationResource extends ReservationResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ],
        ];
    }
}
