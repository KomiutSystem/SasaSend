<?php

namespace App\Http\Requests\Branch;

use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('provider-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'   => ['required', 'string', 'max:255'],
            'code'   => [
                'required', 'string', 'max:20', 'alpha_num:ascii',
                Rule::unique('branches', 'code')
                    ->where('provider_id', app(CurrentProvider::class)->id()),
            ],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
