<?php

namespace App\Http\Requests\Staff;

use App\Models\User;
use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * HR updating a staff member: reassign branch/role, rename, or flip
 * active/suspended (the instant hire/fire switch).
 */
class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('provider-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'      => ['sometimes', 'string', 'max:255'],
            'phone'     => ['sometimes', 'nullable', 'string', 'max:30'],
            'password'  => ['sometimes', 'string', 'min:8'],
            'role'      => ['sometimes', Rule::in(StoreStaffRequest::ASSIGNABLE_ROLES)],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'status'    => ['sometimes', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED])],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $v) {
            if ($this->filled('branch_id')) {
                $exists = DB::table('branches')
                    ->where('id', $this->branch_id)
                    ->where('provider_id', app(CurrentProvider::class)->id())
                    ->exists();

                if (! $exists) {
                    $v->errors()->add('branch_id', 'Branch not found for this provider.');
                }
            }
        });
    }
}
