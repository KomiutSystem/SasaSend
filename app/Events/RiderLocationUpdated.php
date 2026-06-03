<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast when a rider posts a new GPS ping for an out-for-delivery parcel.
 *
 * Channel:  parcel.{trackingCode}   (public — the tracking code is the
 *           capability token a sender/recipient already holds)
 * Payload:  lat, lng, recorded_at ONLY — never the rider's identity or phone.
 *
 * Implements ShouldBroadcast (queued) so a slow/unconfigured Pusher never
 * blocks or fails the rider's ping request; broadcasting happens on the queue.
 */
class RiderLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $trackingCode,
        public float $lat,
        public float $lng,
        public string $recordedAt,
    ) {
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('parcel.'.$this->trackingCode),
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
