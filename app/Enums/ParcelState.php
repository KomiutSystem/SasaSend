<?php

namespace App\Enums;

/**
 * Parcel lifecycle states.
 *
 * spatie/laravel-model-states is NOT installed (requires PHP ^8.4).
 * This enum + an explicit transition guard map powers the state machine.
 *
 * Transition map (what states each state may transition TO):
 *   created              -> ready_for_pickup, received_at_origin, cancelled
 *   received_at_origin   -> ready_for_pickup, in_transit, returned, cancelled
 *   in_transit           -> ready_for_pickup, arrived_at_destination, returned, lost
 *   arrived_at_destination -> ready_for_pickup, out_for_delivery, returned
 *   ready_for_pickup     -> delivered (via confirmDelivery() ONLY), returned, cancelled
 *   out_for_delivery     -> delivered (via confirmDelivery() ONLY), returned, lost
 *   delivered            -> (terminal)
 *   returned             -> (terminal)
 *   lost                 -> (terminal)
 *   cancelled            -> (terminal)
 *
 * The collapsed operational flow is created -> ready_for_pickup -> delivered:
 * staff mark a paid parcel "ready for pickup" directly, and the intermediate
 * milestones (received / in transit / arrived / out for delivery) remain valid
 * targets for backward compatibility (existing/legacy parcels) but are no longer
 * surfaced in the dashboard. ready_for_pickup is thus reachable from every
 * pre-delivery state so no parcel is ever left with no way forward.
 */
enum ParcelState: string
{
    case Created             = 'created';
    case ReceivedAtOrigin    = 'received_at_origin';
    case InTransit           = 'in_transit';
    case ArrivedAtDestination = 'arrived_at_destination';
    case ReadyForPickup      = 'ready_for_pickup';
    case OutForDelivery      = 'out_for_delivery';
    case Delivered           = 'delivered';
    case Returned            = 'returned';
    case Lost                = 'lost';
    case Cancelled           = 'cancelled';

    /**
     * States that cannot be transitioned FROM (terminal states).
     *
     * @return bool
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Delivered,
            self::Returned,
            self::Lost,
            self::Cancelled => true,
            default          => false,
        };
    }

    /**
     * Returns the states that this state may transition to.
     * Does NOT include Delivered — that transition is gated by confirmDelivery().
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            // ready_for_pickup is reachable from every pre-delivery state so the
            // collapsed created -> ready_for_pickup -> delivered flow works and no
            // legacy parcel (in an intermediate state) is ever left stuck.
            self::Created             => [self::ReadyForPickup, self::ReceivedAtOrigin, self::Cancelled],
            self::ReceivedAtOrigin    => [self::ReadyForPickup, self::InTransit, self::Returned, self::Cancelled],
            self::InTransit           => [self::ReadyForPickup, self::ArrivedAtDestination, self::Returned, self::Lost],
            self::ArrivedAtDestination => [self::ReadyForPickup, self::OutForDelivery, self::Returned],
            // Delivered is reachable ONLY via confirmDelivery() — excluded here intentionally.
            self::ReadyForPickup      => [self::Returned, self::Cancelled],
            self::OutForDelivery      => [self::Returned, self::Lost],
            // Terminal states have no allowed transitions.
            default                   => [],
        };
    }

    /**
     * Returns states that may transition to Delivered.
     * Used by confirmDelivery() to validate the precondition.
     *
     * @return list<self>
     */
    public static function confirmableStates(): array
    {
        return [self::ReadyForPickup, self::OutForDelivery];
    }

    /**
     * Human-readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Created              => 'Created',
            self::ReceivedAtOrigin     => 'Received at Origin',
            self::InTransit            => 'In Transit',
            self::ArrivedAtDestination => 'Arrived at Destination',
            self::ReadyForPickup       => 'Ready for Pickup',
            self::OutForDelivery       => 'Out for Delivery',
            self::Delivered            => 'Delivered',
            self::Returned             => 'Returned',
            self::Lost                 => 'Lost',
            self::Cancelled            => 'Cancelled',
        };
    }
}
