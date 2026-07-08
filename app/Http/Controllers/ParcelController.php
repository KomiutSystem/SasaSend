<?php

namespace App\Http\Controllers;

use App\Enums\ParcelState;
use App\Http\Requests\Parcel\StoreParcelRequest;
use App\Http\Requests\Parcel\TransitionRequest;
use App\Http\Requests\Parcel\UpdateParcelRequest;
use App\Http\Resources\ParcelResource;
use App\Http\Resources\TrackingEventResource;
use App\Models\Parcel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ParcelController extends Controller
{
    // -------------------------------------------------------------------------
    // CRUD
    // -------------------------------------------------------------------------

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Parcel::class);

        $parcels = Parcel::query()
            ->when($request->filled('state'), fn ($q) => $q->where('state', $request->state))
            ->latest()
            ->paginate(25);

        return ParcelResource::collection($parcels);
    }

    public function store(StoreParcelRequest $request): JsonResponse
    {
        $this->authorize('create', Parcel::class);

        $data = $request->validated();
        $data['declared_value'] = $data['declared_value'] ?? 0;

        $parcel = Parcel::create($data);

        // Write initial tracking event.
        $parcel->appendTrackingEvent('parcel_created', [
            'actor_type' => get_class($request->user()),
            'actor_id'   => $request->user()->id,
        ]);

        // Notify both parties only when there's nothing left to pay: a
        // fee-bearing parcel is announced when its delivery fee is settled
        // (STK / till / cash), a fee-free one right away — customers are never
        // told about a parcel before it has been paid for.
        if (! $parcel->hasChargeableFee()) {
            $parcel->sendBookingNotifications();
        }

        return (new ParcelResource($parcel))
            ->response()
            ->setStatusCode(201);
    }

    public function show(string $code): ParcelResource
    {
        $parcel = $this->findByCode($code);
        $this->authorize('view', $parcel);

        return new ParcelResource($parcel);
    }

    public function update(UpdateParcelRequest $request, string $code): ParcelResource
    {
        $parcel = $this->findByCode($code);
        $this->authorize('update', $parcel);

        $parcel->update($request->validated());

        return new ParcelResource($parcel->fresh());
    }

    public function destroy(string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('delete', $parcel);

        $parcel->delete();

        return response()->json(['message' => 'Parcel deleted.']);
    }

    // -------------------------------------------------------------------------
    // State-transition actions
    // -------------------------------------------------------------------------

    /**
     * POST /parcels/{code}/receive
     * created → received_at_origin
     */
    public function receive(TransitionRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('receive', $parcel);

        $transitioned = $parcel->transitionTo(
            ParcelState::ReceivedAtOrigin,
            $this->buildContext($request)
        );

        return $this->transitionResponse($parcel, $transitioned);
    }

    /**
     * POST /parcels/{code}/handover
     * received_at_origin → in_transit
     */
    public function handover(TransitionRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('handover', $parcel);

        $transitioned = $parcel->transitionTo(
            ParcelState::InTransit,
            $this->buildContext($request)
        );

        return $this->transitionResponse($parcel, $transitioned);
    }

    /**
     * POST /parcels/{code}/arrive
     * in_transit → arrived_at_destination
     */
    public function arrive(TransitionRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('arrive', $parcel);

        $transitioned = $parcel->transitionTo(
            ParcelState::ArrivedAtDestination,
            $this->buildContext($request)
        );

        return $this->transitionResponse($parcel, $transitioned);
    }

    /**
     * POST /parcels/{code}/ready
     * arrived_at_destination → ready_for_pickup
     */
    public function ready(TransitionRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('ready', $parcel);

        $transitioned = $parcel->transitionTo(
            ParcelState::ReadyForPickup,
            $this->buildContext($request)
        );

        // Tell the recipient (only) it has arrived and is ready to collect — but
        // only on a FRESH transition AND only once the fee is settled, so we
        // never announce a parcel (or reference its delivery code) before it is
        // paid for. The dashboard also hides this action until payment lands;
        // this is the belt-and-suspenders backstop for any direct API call.
        if ($transitioned && $parcel->isFeeSettled()) {
            $parcel->sendReadyForPickupNotification();
        }

        return $this->transitionResponse($parcel, $transitioned);
    }

    /**
     * POST /parcels/{code}/dispatch
     * arrived_at_destination → out_for_delivery
     */
    public function dispatch(TransitionRequest $request, string $code): JsonResponse
    {
        $parcel = $this->findByCode($code);
        $this->authorize('dispatch', $parcel);

        $transitioned = $parcel->transitionTo(
            ParcelState::OutForDelivery,
            $this->buildContext($request)
        );

        // No SMS for in-between milestones — customers track with the code instead.
        return $this->transitionResponse($parcel, $transitioned);
    }

    // -------------------------------------------------------------------------
    // Tracking events
    // -------------------------------------------------------------------------

    /**
     * GET /parcels/{code}/events
     */
    public function events(string $code): AnonymousResourceCollection
    {
        $parcel = $this->findByCode($code);
        $this->authorize('viewEvents', $parcel);

        $events = $parcel->trackingEvents()->get();

        return TrackingEventResource::collection($events);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function findByCode(string $code): Parcel
    {
        return Parcel::where('tracking_code', $code)->firstOrFail();
    }

    private function buildContext(TransitionRequest $request): array
    {
        $context = $request->only(['actor_type', 'actor_id', 'location', 'note']);

        // Default actor to the authenticated user if not explicitly overridden.
        if (empty($context['actor_type']) && empty($context['actor_id'])) {
            $context['actor_type'] = get_class($request->user());
            $context['actor_id']   = $request->user()->id;
        }

        return $context;
    }

    private function transitionResponse(Parcel $parcel, bool $transitioned): JsonResponse
    {
        return response()->json([
            'data'        => new ParcelResource($parcel->fresh()),
            'transitioned' => $transitioned,
            'message'     => $transitioned
                ? 'Parcel state updated.'
                : 'Parcel is already in the requested state (no-op).',
        ]);
    }
}
