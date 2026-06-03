<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePlanRequest;
use App\Http\Requests\Admin\UpdatePlanRequest;
use App\Http\Resources\PlanResource;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Super-admin CRUD for subscription plans.
 *
 * Plans are global (not tenant-scoped). All money fields are integer minor units.
 */
class PlanController extends Controller
{
    /**
     * List all subscription plans.
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $plans = SubscriptionPlan::paginate(25);

        return PlanResource::collection($plans);
    }

    /**
     * Create a new subscription plan.
     */
    public function store(StorePlanRequest $request): JsonResponse
    {
        $this->authorize('create', SubscriptionPlan::class);

        $plan = SubscriptionPlan::create($request->validated());

        return (new PlanResource($plan))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a single subscription plan.
     */
    public function show(SubscriptionPlan $plan): PlanResource
    {
        $this->authorize('view', $plan);

        return new PlanResource($plan);
    }

    /**
     * Update a subscription plan.
     */
    public function update(UpdatePlanRequest $request, SubscriptionPlan $plan): PlanResource
    {
        $this->authorize('update', $plan);

        $plan->update($request->validated());

        return new PlanResource($plan);
    }

    /**
     * Delete a subscription plan.
     */
    public function destroy(SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('delete', $plan);

        $plan->delete();

        return response()->json(null, 204);
    }
}
