<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Paginated list in the approved contract shape: `data` + `meta {current_page, per_page, total, last_page}`
 * (no `links`). Serialization only; the space relation is eager-loaded by the Repository.
 */
class ReservationCollection extends ResourceCollection
{
    public $collects = ReservationResource::class;

    /**
     * @param  array<string, mixed>  $paginated
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return ['meta' => [
            'current_page' => $paginated['current_page'],
            'per_page' => $paginated['per_page'],
            'total' => $paginated['total'],
            'last_page' => $paginated['last_page'],
        ]];
    }
}
