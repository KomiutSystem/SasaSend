<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicPlanResource;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, unauthenticated listing of subscription plans for the self-service
 * signup page. Only plans flagged is_public are returned.
 */
class PublicPlanController extends Controller
{
    /**
     * GET /api/plans
     *
     * List the publicly-visible subscription plans.
     */
    public function index(): AnonymousResourceCollection
    {
        return PublicPlanResource::collection(
            SubscriptionPlan::public()->get()
        );
    }
}
