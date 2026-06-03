<?php

namespace App\Http\Requests\Rider;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\Rider::class);
    }

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:255'],
            'phone'  => ['required', 'phone:AUTO'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    /**
     * Return validated data with phone normalized to E.164.
     *
     * @return array<string, mixed>
     */
    public function validatedData(): array
    {
        $data = $this->validated();

        // Normalize phone to E.164 using propaganistas/laravel-phone.
        // phone($value) returns a PhoneNumber object; format(E164) gives +254...
        $data['phone'] = phone($data['phone'], 'AUTO')->formatE164();

        // Default status so the freshly-created model carries it in the
        // response (the DB default only applies after a reload).
        $data['status'] ??= 'active';

        return $data;
    }
}
