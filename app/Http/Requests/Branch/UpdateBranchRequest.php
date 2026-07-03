<?php

namespace App\Http\Requests\Branch;

use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('provider-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'   => ['sometimes', 'string', 'max:255'],
            'code'   => [
                'sometimes', 'string', 'max:20', 'alpha_num:ascii',
                Rule::unique('branches', 'code')
                    ->where('provider_id', app(CurrentProvider::class)->id())
                    ->ignore($this->route('branch')),
            ],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ];
    }
}
