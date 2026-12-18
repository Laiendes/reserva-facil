<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListReservationsRequest;
use App\Http\Resources\AdminReservationCollection;
use App\Services\ReservationService;

class AdminReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservationService) {}

    public function index(AdminListReservationsRequest $request): AdminReservationCollection
    {
        return new AdminReservationCollection(
            $this->reservationService->adminList($request->filters(), $request->page(), $request->perPage()),
        );
    }
}
