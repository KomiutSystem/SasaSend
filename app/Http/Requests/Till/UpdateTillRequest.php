<?php

namespace App\Http\Requests\Till;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['provider-admin', 'manager']) ?? false;
    }

    public function rules(): array
    {
        return [
            'name'        => ['sometimes', 'string', 'max:255'],
            'till_number' => [
                'sometimes', 'string', 'regex:/^\d{4,10}$/',
                Rule::unique('tills', 'till_number')->ignore($this->route('till')),
            ],
            'status'      => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
