<?php

namespace App\Http\Requests\Till;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registering an M-Pesa till. Admins can attach it to any branch; managers
 * only to their own branch (enforced in the controller, where the caller's
 * branch is known).
 */
class StoreTillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['provider-admin', 'manager']) ?? false;
    }

    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255'],
            // Globally unique — it is the C2B correlation key across ALL tenants.
            'till_number' => ['required', 'string', 'regex:/^\d{4,10}$/', 'unique:tills,till_number'],
            'branch_id'   => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'till_number.regex'  => 'Till number must be 4–10 digits.',
            'till_number.unique' => 'This till number is already registered.',
        ];
    }
}
