<?php

namespace App\Enums;

enum ReservationStatusEnum: string
{
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
}
