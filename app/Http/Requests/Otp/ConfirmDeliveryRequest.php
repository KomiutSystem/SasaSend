<?php

namespace App\Http\Requests\Otp;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Request for POST /parcels/{code}/confirm
 *
 * The agent or rider submits the numeric OTP code that the recipient read to them.
 */
class ConfirmDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is handled in the controller via $this->authorize() on the policy.
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'digits_between:4,10'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required'         => 'The OTP code is required.',
            'code.digits_between'   => 'The OTP code must be between 4 and 10 digits.',
        ];
    }
}
