<?php

namespace App\Http\Requests\PickupPoint;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for PUT/PATCH /pickup-points/{pickupPoint}.
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is delegated to PickupPointPolicy via the controller.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'            => ['sometimes', 'required', 'string', 'max:255'],
            'country'         => ['sometimes', 'required', 'string', 'size:2'],
            'region'          => ['nullable', 'string', 'max:255'],
            'town'            => ['sometimes', 'required', 'string', 'max:255'],
            'address'         => ['sometimes', 'required', 'string', 'max:500'],
            'lat'             => ['nullable', 'numeric', 'between:-90,90'],
            'lng'             => ['nullable', 'numeric', 'between:-180,180'],
            'contact_phone'   => ['nullable', 'string', 'max:20'],
            'operating_hours' => ['nullable', 'string', 'max:500'],
            'status'          => ['nullable', 'string', 'in:active,inactive'],
        ];
    }
}
