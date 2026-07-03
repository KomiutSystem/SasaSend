<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast when a rider posts a new GPS ping for an out-for-delivery parcel.
 *
 * Channel:  parcel.{id}   (PRIVATE — live GPS is sensitive; only a same-tenant
 *           authenticated user may subscribe, and only while the parcel is
 *           out_for_delivery. See routes/channels.php.)
 * Payload:  lat, lng, recorded_at ONLY — never the rider's identity or phone.
 *
 * Implements ShouldBroadcast (queued) so a slow/unconfigured Pusher never
 * blocks or fails the rider's ping request; broadcasting happens on the queue.
 */
class RiderLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $parcelId,
        public string $trackingCode,
        public float $lat,
        public float $lng,
        public string $recordedAt,
    ) {
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('parcel.'.$this->parcelId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'location.updated';
    }

    /**
     * The public-safe payload. No PII.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'lat'         => $this->lat,
            'lng'         => $this->lng,
            'recorded_at' => $this->recordedAt,
        ];
    }
}
