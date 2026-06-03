<?php

namespace App\Http\Requests\ParcelLeg;

use App\Enums\LegType;
use App\Models\PickupPoint;
use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the payload for creating a new ParcelLeg.
 *
 * Tenant defense-in-depth: any supplied pickup-point ids are validated to belong
 * to the currently active provider.
 */
class StoreParcelLegRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Gate/policy check is performed in the controller via $this->authorize('create', ParcelLeg::class)
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $providerId = app(CurrentProvider::class)->id();

        return [
            'sequence' => ['required', 'integer', 'min:1'],

            'leg_type' => ['required', Rule::in(LegType::values())],

            'from_pickup_point_id' => [
                'nullable',
                'integer',
                Rule::exists('pickup_points', 'id')->where('provider_id', $providerId),
            ],

            'to_pickup_point_id' => [
                'nullable',
                'integer',
                Rule::exists('pickup_points', 'id')->where('provider_id', $providerId),
            ],

            'from_label' => ['required', 'string', 'max:255'],

            'to_label' => ['required', 'string', 'max:255'],

            'carrier_reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
