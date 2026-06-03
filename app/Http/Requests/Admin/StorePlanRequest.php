<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates creating a new subscription plan.
 *
 * All money fields are integer minor units.
 */
class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255'],
            'monthly_price'       => ['required', 'integer', 'min:0'],
            'currency'            => ['required', 'string', 'size:3'],
            'parcel_quota'        => ['required', 'integer', 'min:0'],
            'overage_unit_price'  => ['required', 'integer', 'min:0'],
        ];
    }
}
