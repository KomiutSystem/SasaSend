<?php

namespace App\Http\Requests\User;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Authorization is handled by UserPolicy.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Roles a provider-admin is allowed to assign within their tenant.
        $allowedRoles = [
            RoleSeeder::ROLES[1], // provider-admin
            RoleSeeder::ROLES[2], // agent
            RoleSeeder::ROLES[3], // rider
        ];

        return [
            'name'     => ['sometimes', 'string', 'max:255'],
            'email'    => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'password' => ['sometimes', 'string', 'min:8'],
            'role'     => ['sometimes', 'string', Rule::in($allowedRoles)],
            'active'   => ['sometimes', 'boolean'],
        ];
    }
}
