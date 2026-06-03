<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rider\StoreRequest;
use App\Http\Requests\Rider\UpdateRequest;
use App\Http\Resources\RiderResource;
use App\Models\Rider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RiderController extends Controller
{
    /**
     * List all riders for the current provider (tenant-scoped by global scope).
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Rider::class);

        return RiderResource::collection(Rider::query()->latest()->get());
    }

    /**
     * Create a new rider for the current provider.
     */
    public function store(StoreRequest $request): JsonResponse
    {
        $rider = Rider::create($request->validatedData());

        return (new RiderResource($rider))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a single rider (route-model binding auto-applies tenant scope).
     */
    public function show(Rider $rider): RiderResource
    {
        $this->authorize('view', $rider);

        return new RiderResource($rider);
    }

    /**
     * Update a rider's details.
     */
    public function update(UpdateRequest $request, Rider $rider): RiderResource
    {
        $rider->update($request->validatedData());

        return new RiderResource($rider);
    }

    /**
     * Delete a rider.
     */
    public function destroy(Rider $rider): JsonResponse
    {
        $this->authorize('delete', $rider);

        $rider->delete();

        return response()->json(null, 204);
    }
}
