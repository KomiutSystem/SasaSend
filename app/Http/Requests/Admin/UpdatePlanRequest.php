<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates updating an existing subscription plan.
 *
 * All money fields are integer minor units.
 */
class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'                => ['sometimes', 'string', 'max:255'],
            'monthly_price'       => ['sometimes', 'integer', 'min:0'],
            'currency'            => ['sometimes', 'string', 'size:3'],
            'parcel_quota'        => ['sometimes', 'integer', 'min:0'],
            'overage_unit_price'  => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
