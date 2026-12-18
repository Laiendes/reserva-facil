<?php

namespace App\Http\Resources;

/** Paginated administrative list: same `data` + `meta` shape as ReservationCollection. */
class AdminReservationCollection extends ReservationCollection
{
    public $collects = AdminReservationResource::class;
}
