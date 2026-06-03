<?php

namespace Database\Seeders;

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\PickupPoint;
use App\Models\Rider;
use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Database\Seeder;

/**
 * Populates the demo provider with riders and parcels across various states so
 * the operator dashboard shows real data. Idempotent: only runs when the demo
 * provider has no parcels yet.
 */
class DemoParcelsSeeder extends Seeder
{
    public function run(): void
    {
        $provider = User::where('email', 'admin@demo.test')->first()?->provider;
        if (! $provider) {
            return;
        }

        app(CurrentProvider::class)->set($provider->id);

        try {
            $pickup = PickupPoint::first();

            Rider::firstOrCreate(
                ['provider_id' => $provider->id, 'phone' => '+254712345678'],
                ['name' => 'James Otieno', 'status' => 'active'],
            );
            Rider::firstOrCreate(
                ['provider_id' => $provider->id, 'phone' => '+254723456789'],
                ['name' => 'Mary Akinyi', 'status' => 'active'],
            );

            if (Parcel::count() === 0) {
                $rows = [
                    ['Bob Recipient', ParcelState::OutForDelivery, 'door', 'Westlands, Nairobi'],
                    ['Jane Wanjiru', ParcelState::InTransit, 'pickup', null],
                    ['Peter Kamau', ParcelState::Delivered, 'door', 'Kilimani, Nairobi'],
                    ['Grace Njeri', ParcelState::ReadyForPickup, 'pickup', null],
                    ['Sam Odhiambo', ParcelState::Delivered, 'door', 'Kisumu CBD'],
                    ['Faith Chebet', ParcelState::ArrivedAtDestination, 'pickup', null],
                    ['Brian Mwangi', ParcelState::OutForDelivery, 'door', 'Nakuru Town'],
                    ['Lucy Atieno', ParcelState::Created, 'pickup', null],
                    ['David Kiptoo', ParcelState::InTransit, 'door', 'Eldoret'],
                    ['Nancy Wairimu', ParcelState::Delivered, 'pickup', null],
                ];

                foreach ($rows as $i => [$name, $state, $type, $address]) {
                    Parcel::create([
                        'provider_id'                 => $provider->id,
                        'sender_name'                 => 'Acme Online Shop',
                        'sender_phone'                => '+254700000000',
                        'recipient_name'              => $name,
                        'recipient_phone'             => '+25471100000' . $i,
                        'origin_pickup_point_id'      => $pickup?->id,
                        'delivery_type'               => $type,
                        'destination_address'         => $address,
                        'destination_pickup_point_id' => $type === 'pickup' ? $pickup?->id : null,
                        'declared_value'              => ($i + 1) * 1500,
                        'state'                        => $state,
                    ]);
                }
            }
        } finally {
            app(CurrentProvider::class)->set(null);
        }
    }
}
