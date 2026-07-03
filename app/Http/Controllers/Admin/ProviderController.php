<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProviderRequest;
use App\Http\Requests\Admin\UpdateProviderRequest;
use App\Http\Resources\ProviderResource;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Super-admin CRUD for providers.
 *
 * Creating a provider also creates an initial provider-admin user and assigns
 * the 'provider-admin' role + links them to the provider.
 */
class ProviderController extends Controller
{
    /**
     * List all providers.
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Provider::class);

        $providers = Provider::with('subscriptionPlan')->paginate(25);

        return ProviderResource::collection($providers);
    }

    /**
     * Create a new provider plus its initial provider-admin user.
     */
    public function store(StoreProviderRequest $request): JsonResponse
    {
        $this->authorize('create', Provider::class);

        $result = DB::transaction(function () use ($request): array {
            $data = $request->safe()->except([
                'admin_name', 'admin_email', 'admin_password',
            ]);

            // White-label conveniences for manual onboarding from the console:
            // slug defaults to the subdomain; display_name to the legal name.
            $data['slug'] ??= $data['subdomain'] ?? null;
            $data['display_name'] ??= $data['name'];

            // Every provider we onboard is a live, active customer (no trial).
            $data['status'] ??= Provider::STATUS_ACTIVE;

            $provider = Provider::create($data);

            $admin = User::create([
                'name'        => $request->admin_name,
                'email'       => $request->admin_email,
                'password'    => Hash::make($request->admin_password),
                'provider_id' => $provider->id,
            ]);

            $admin->assignRole('provider-admin');

            return ['provider' => $provider, 'admin' => $admin];
        });

        $result['provider']->load('subscriptionPlan');

        return (new ProviderResource($result['provider']))
            ->additional(['meta' => ['admin_user_id' => $result['admin']->id]])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Show a single provider.
     */
    public function show(Provider $provider): ProviderResource
    {
        $this->authorize('view', $provider);

        $provider->load('subscriptionPlan');

        return new ProviderResource($provider);
    }

    /**
     * Update a provider.
     */
    public function update(UpdateProviderRequest $request, Provider $provider): ProviderResource
    {
        $this->authorize('update', $provider);

        $provider->update($request->validated());
        $provider->load('subscriptionPlan');

        return new ProviderResource($provider);
    }

    /**
     * Delete a provider.
     */
    public function destroy(Provider $provider): JsonResponse
    {
        $this->authorize('delete', $provider);

        $provider->delete();

        return response()->json(null, 204);
    }
}
