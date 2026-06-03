<?php

namespace App\Http\Requests\ParcelLeg;

use App\Enums\LegStatus;
use App\Enums\LegType;
use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the payload for updating an existing ParcelLeg.
 *
 * All fields are optional (PATCH semantics). Only the fields present in the
 * request are updated. Status transitions are validated by the controller
 * after this request passes; this request only validates that the value is a
 * known LegStatus string.
 */
class UpdateParcelLegRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Gate/policy check is performed in the controller.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $providerId = app(CurrentProvider::class)->id();

        return [
            'sequence' => ['sometimes', 'integer', 'min:1'],

            'leg_type' => ['sometimes', Rule::in(LegType::values())],

            'from_pickup_point_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('pickup_points', 'id')->where('provider_id', $providerId),
            ],

            'to_pickup_point_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('pickup_points', 'id')->where('provider_id', $providerId),
            ],

            'from_label' => ['sometimes', 'string', 'max:255'],

            'to_label' => ['sometimes', 'string', 'max:255'],

            'carrier_reference' => ['sometimes', 'nullable', 'string', 'max:255'],

            'status' => ['sometimes', Rule::in(LegStatus::values())],
        ];
    }
}
