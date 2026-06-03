<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionRequest;
use App\Http\Requests\Admin\UpdateSubscriptionRequest;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Super-admin management of provider subscriptions.
 *
 * Subscriptions record what plan a provider is on and for what period.
 * Billing module (9) will consume these for invoice generation.
 */
class SubscriptionController extends Controller
{
    /**
     * List all subscriptions (all tenants visible to super-admin).
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Subscription::class);

        // BelongsToProvider global scope is bypassed for super-admin (null provider),
        // so this sees all subscriptions across all providers.
        $subscriptions = Subscription::with('subscriptionPlan')
            ->orderBy('created_at', 'desc')
            ->paginate(25);

        return SubscriptionResource::collection($subscriptions);
    }

    /**
     * Create a new subscription for a provider.
     */
    public function store(StoreSubscriptionRequest $request): JsonResponse
    {
        $this->authorize('create', Subscription::class);

        $subscription = Subscription::create($request->validated());
        $subscription->load('subscriptionPlan');

        return (new SubscriptionResource($subscription))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a single subscription.
     */
    public function show(Subscription $subscription): SubscriptionResource
    {
        $this->authorize('view', $subscription);

        $subscription->load('subscriptionPlan');

        return new SubscriptionResource($subscription);
    }

    /**
     * Update a subscription (e.g., change status, extend period, change plan).
     */
    public function update(UpdateSubscriptionRequest $request, Subscription $subscription): SubscriptionResource
    {
        $this->authorize('update', $subscription);

        $subscription->update($request->validated());
        $subscription->load('subscriptionPlan');

        return new SubscriptionResource($subscription);
    }
}
