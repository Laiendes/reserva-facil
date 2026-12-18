<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Domain\SpaceNotFoundException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSpaceRequest;
use App\Http\Requests\UpdateSpaceRequest;
use App\Http\Resources\SpaceResource;
use App\Services\SpaceService;
use App\Support\RouteId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SpaceController extends Controller
{
    public function __construct(private readonly SpaceService $spaceService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SpaceResource::collection($this->spaceService->list($request->user()));
    }

    public function show(Request $request, string $space): SpaceResource
    {
        $id = RouteId::parse($space) ?? throw new SpaceNotFoundException;

        return SpaceResource::make($this->spaceService->show($request->user(), $id));
    }

    public function store(StoreSpaceRequest $request): JsonResponse
    {
        $space = $this->spaceService->create($request->validated());

        return SpaceResource::make($space)->response()->setStatusCode(201);
    }

    public function update(UpdateSpaceRequest $request, string $space): SpaceResource
    {
        $id = RouteId::parse($space) ?? throw new SpaceNotFoundException;

        return SpaceResource::make($this->spaceService->update($id, $request->validated()));
    }
}
