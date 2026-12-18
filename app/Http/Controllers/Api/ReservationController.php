<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Domain\ReservationNotFoundException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListReservationsRequest;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Resources\ReservationCollection;
use App\Http\Resources\ReservationResource;
use App\Services\ReservationService;
use App\Support\RouteId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservationService) {}

    public function index(ListReservationsRequest $request): ReservationCollection
    {
        return new ReservationCollection($this->reservationService->listMine($request->user(), $request->page(), $request->perPage()));
    }

    public function show(Request $request, string $reservation): ReservationResource
    {
        $id = RouteId::parse($reservation) ?? throw new ReservationNotFoundException;

        return ReservationResource::make($this->reservationService->showMine($request->user(), $id));
    }

    public function cancel(Request $request, string $reservation): ReservationResource
    {
        $id = RouteId::parse($reservation) ?? throw new ReservationNotFoundException;

        return ReservationResource::make($this->reservationService->cancel($request->user(), $id));
    }

    public function store(StoreReservationRequest $request): JsonResponse
    {
        $reservation = $this->reservationService->create($request->user(), $request->validated());

        return ReservationResource::make($reservation)->response()->setStatusCode(201);
    }
}
