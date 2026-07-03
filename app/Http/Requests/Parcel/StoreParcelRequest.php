<?php

namespace App\Http\Requests\Parcel;

use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class StoreParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['provider-admin', 'manager', 'agent']) ?? false;
    }

    public function rules(): array
    {
        return [
            'sender_name'                 => ['required', 'string', 'max:255'],
            'sender_phone'                => ['required', 'string', 'max:30'],
            'recipient_name'              => ['required', 'string', 'max:255'],
            'recipient_phone'             => ['required', 'string', 'max:30'],
            'origin_pickup_point_id'      => ['nullable', 'integer'],
            'delivery_type'               => ['required', 'string', 'in:pickup,door'],
            'destination_pickup_point_id' => ['nullable', 'integer'],
            'destination_address'         => ['nullable', 'string', 'max:500'],
            'declared_value'              => ['nullable', 'integer', 'min:0'],
            // Delivery fee in MINOR UNITS (KES ×100), like declared_value.
            'delivery_fee'                => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $v) {
            $providerId = app(CurrentProvider::class)->id();

            // Validate origin_pickup_point_id belongs to this provider.
            // Uses DB::table() so we don't depend on the PickupPoint model class existing yet.
            if ($this->filled('origin_pickup_point_id') && \Schema::hasTable('pickup_points')) {
                $exists = DB::table('pickup_points')
                    ->where('id', $this->origin_pickup_point_id)
                    ->when($providerId !== null, fn ($q) => $q->where('provider_id', $providerId))
                    ->exists();
                if (! $exists) {
                    $v->errors()->add('origin_pickup_point_id', 'Origin pickup point not found for this provider.');
                }
            }

            // Validate destination_pickup_point_id belongs to this provider.
            if ($this->filled('destination_pickup_point_id') && \Schema::hasTable('pickup_points')) {
                $exists = DB::table('pickup_points')
                    ->where('id', $this->destination_pickup_point_id)
                    ->when($providerId !== null, fn ($q) => $q->where('provider_id', $providerId))
                    ->exists();
                if (! $exists) {
                    $v->errors()->add('destination_pickup_point_id', 'Destination pickup point not found for this provider.');
                }
            }

            // pickup delivery type requires destination_pickup_point_id.
            if ($this->delivery_type === 'pickup' && ! $this->filled('destination_pickup_point_id')) {
                $v->errors()->add('destination_pickup_point_id', 'A destination pickup point is required for pickup delivery type.');
            }

            // door delivery type requires destination_address.
            if ($this->delivery_type === 'door' && ! $this->filled('destination_address')) {
                $v->errors()->add('destination_address', 'A destination address is required for door delivery type.');
            }
        });
    }
}
