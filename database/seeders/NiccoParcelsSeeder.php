<?php

namespace Database\Seeders;

use App\Enums\ParcelState;
use App\Models\Parcel;
use App\Models\ParcelLocationPing;
use App\Models\PickupPoint;
use App\Models\Provider;
use App\Models\Rider;
use App\Support\CurrentProvider;
use Illuminate\Database\Seeder;

/**
 * Demo data for the Nicco Movers tenant so the dashboard shows real parcels —
 * including one LIVE out-for-delivery parcel with a GPS breadcrumb trail from
 * Githurai 45 toward Ruiru, so live tracking is visible immediately.
 *
 * Idempotent: only seeds parcels when Nicco has none yet.
 * Run: php artisan db:seed --class=NiccoParcelsSeeder
 */
class NiccoParcelsSeeder extends Seeder
{
    public function run(): void
    {
        $provider = Provider::where('slug', 'nicco-movers')->first();
        if (! $provider) {
            return;
        }

        app(CurrentProvider::class)->set($provider->id);

        try {
            $pickup = PickupPoint::where('provider_id', $provider->id)->first();

            $rider = Rider::firstOrCreate(
                ['provider_id' => $provider->id, 'phone' => '+254712987001'],
                ['name' => 'Kevin Mwangi', 'status' => 'active'],
            );
            Rider::firstOrCreate(
                ['provider_id' => $provider->id, 'phone' => '+254712987002'],
                ['name' => 'Brian Otieno', 'status' => 'active'],
            );

            if (Parcel::count() > 0) {
                return; // already seeded
            }

            // A spread of parcels across the delivery lifecycle.
            $rows = [
                ['Mama Mboga Stores',    'Achieng Otieno',  ParcelState::Created,               'pickup', null],
                ['Thika Hardware',       'Daniel Kibet',    ParcelState::InTransit,             'door',   'Juja, Thika Road'],
                ['Ruiru Pharmacy',       'Esther Wambui',   ParcelState::ArrivedAtDestination,  'pickup', null],
                ['Githurai Electronics', 'Paul Maina',      ParcelState::ReadyForPickup,        'pickup', null],
                ['Naivas Kahawa',        'Cynthia Adhiambo',ParcelState::Delivered,             'door',   'Kahawa West, Nairobi'],
                ['Quickmart Ruiru',      'Felix Mutua',     ParcelState::Delivered,             'pickup', null],
            ];

            foreach ($rows as $i => [$sender, $name, $state, $type, $address]) {
                Parcel::create([
                    'provider_id'                 => $provider->id,
                    'sender_name'                 => $sender,
                    'sender_phone'                => '+25470000010' . $i,
                    'recipient_name'              => $name,
                    'recipient_phone'             => '+25470500011' . $i,
                    'origin_pickup_point_id'      => $pickup?->id,
                    'delivery_type'               => $type,
                    'destination_address'         => $address,
                    'destination_pickup_point_id' => $type === 'pickup' ? $pickup?->id : null,
                    'declared_value'              => ($i + 2) * 1200,
                    'state'                        => $state,
                ]);
            }

            // ---- The LIVE parcel: out for delivery, with a GPS trail ----
            $live = Parcel::create([
                'provider_id'            => $provider->id,
                'sender_name'            => 'Jumia Vendor',
                'sender_phone'           => '+254700111222',
                'recipient_name'         => 'Mercy Njoki',
                'recipient_phone'        => '+254705000999',
                'origin_pickup_point_id' => $pickup?->id,
                'delivery_type'          => 'door',
                'destination_address'    => 'Ruiru Bypass, near Spur Mall',
                'declared_value'         => 4500,
                'state'                  => ParcelState::OutForDelivery,
            ]);

            $live->assignRider($rider);

            // Breadcrumb trail: Githurai 45 -> Ruiru. Latest ping = ~now (live).
            $trail = [
                [-1.19640, 36.92360],
                [-1.18200, 36.93600],
                [-1.16700, 36.94700],
                [-1.15400, 36.95500],
                [-1.14700, 36.95750],
            ];
            $n = count($trail);
            foreach ($trail as $j => [$lat, $lng]) {
                ParcelLocationPing::create([
                    'provider_id' => $provider->id,
                    'parcel_id'   => $live->id,
                    'rider_id'    => $rider->id,
                    'lat'         => $lat,
                    'lng'         => $lng,
                    'accuracy'    => 12,
                    'recorded_at' => now()->subMinutes(($n - 1 - $j) * 3),
                ]);
            }
        } finally {
            app(CurrentProvider::class)->set(null);
        }
    }
}
