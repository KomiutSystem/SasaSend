<?php

namespace App\Http\Requests\Parcel;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared request for parcel state-transition action endpoints.
 * The actual transition is performed by the controller based on the route.
 */
class TransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['provider-admin', 'manager', 'agent', 'rider']) ?? false;
    }

    public function rules(): array
    {
        return [
            'actor_type' => ['nullable', 'string', 'max:100'],
            'actor_id'   => ['nullable', 'integer'],
            'location'   => ['nullable', 'string', 'max:255'],
            'note'       => ['nullable', 'string', 'max:1000'],
        ];
    }
}
