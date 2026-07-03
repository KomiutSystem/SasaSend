<?php

namespace App\Http\Requests\Staff;

use App\Support\CurrentProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * HR creating a staff member (manager / agent / rider).
 *
 * Managers MUST be pinned to a branch — that branch is the boundary of what
 * they can see (its tills, its payments). Agents/riders may optionally have one.
 */
class StoreStaffRequest extends FormRequest
{
    /** Roles HR can hand out. provider-admin is deliberately NOT assignable here. */
    public const ASSIGNABLE_ROLES = ['manager', 'agent', 'rider'];

    public function authorize(): bool
    {
        return $this->user()?->hasRole('provider-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'max:255'],
            'email'     => ['required', 'email', 'max:255', 'unique:users,email'],
            // Riders get an operational Rider row keyed on their phone, so it's
            // mandatory for them (and useful contact info for everyone else).
            'phone'     => ['nullable', 'string', 'max:30', 'required_if:role,rider'],
            'password'  => ['required', 'string', 'min:8'],
            'role'      => ['required', Rule::in(self::ASSIGNABLE_ROLES)],
            'branch_id' => ['nullable', 'integer', 'required_if:role,manager'],
        ];
    }

    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $v) {
            // branch_id must be one of THIS provider's branches.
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

    public function messages(): array
    {
        return [
            'branch_id.required_if' => 'A manager must be assigned to a branch.',
            'phone.required_if'     => 'A rider must have a phone number.',
        ];
    }
}
