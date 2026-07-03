<?php

namespace App\Http\Requests\Parcel;

use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class UpdateParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['provider-admin', 'manager', 'agent']) ?? false;
    }

    public function rules(): array
    {
        return [
            'sender_name'                 => ['sometimes', 'string', 'max:255'],
            'sender_phone'                => ['sometimes', 'string', 'max:30'],
            'recipient_name'              => ['sometimes', 'string', 'max:255'],
            'recipient_phone'             => ['sometimes', 'string', 'max:30'],
            'origin_pickup_point_id'      => ['sometimes', 'nullable', 'integer'],
            'delivery_type'               => ['sometimes', 'string', 'in:pickup,door'],
            'destination_pickup_point_id' => ['sometimes', 'nullable', 'integer'],
            'destination_address'         => ['sometimes', 'nullable', 'string', 'max:500'],
            'declared_value'              => ['sometimes', 'integer', 'min:0'],
            // Delivery fee in MINOR UNITS (KES ×100), like declared_value.
            'delivery_fee'                => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $v) {
            $providerId = app(CurrentProvider::class)->id();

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

            if ($this->filled('destination_pickup_point_id') && \Schema::hasTable('pickup_points')) {
                $exists = DB::table('pickup_points')
                    ->where('id', $this->destination_pickup_point_id)
                    ->when($providerId !== null, fn ($q) => $q->where('provider_id', $providerId))
                    ->exists();
                if (! $exists) {
                    $v->errors()->add('destination_pickup_point_id', 'Destination pickup point not found for this provider.');
                }
            }
        });
    }
}
