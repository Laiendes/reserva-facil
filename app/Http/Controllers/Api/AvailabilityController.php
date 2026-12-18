<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Domain\SpaceNotFoundException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Resources\AvailabilityResource;
use App\Services\AvailabilityService;
use App\Support\RouteId;

class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityService $availabilityService) {}

    public function show(AvailabilityRequest $request, string $space): AvailabilityResource
    {
        $id = RouteId::parse($space) ?? throw new SpaceNotFoundException;

        return AvailabilityResource::make($this->availabilityService->availability($request->user(), $id, $request->queryDate()));
    }
}
