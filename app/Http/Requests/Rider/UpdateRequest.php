<?php

namespace App\Http\Requests\Rider;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var \App\Models\Rider $rider */
        $rider = $this->route('rider');

        return $this->user()->can('update', $rider);
    }

    public function rules(): array
    {
        return [
            'name'   => ['sometimes', 'string', 'max:255'],
            'phone'  => ['sometimes', 'phone:AUTO'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    /**
     * Return validated data with phone normalized to E.164 (if present).
     *
     * @return array<string, mixed>
     */
    public function validatedData(): array
    {
        $data = $this->validated();

        if (isset($data['phone'])) {
            $data['phone'] = phone($data['phone'], 'AUTO')->formatE164();
        }

        return $data;
    }
}
