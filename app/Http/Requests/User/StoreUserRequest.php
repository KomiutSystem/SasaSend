<?php

namespace App\Http\Requests\User;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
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
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role'     => ['required', 'string', Rule::in($allowedRoles)],
        ];
    }
}
