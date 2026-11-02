<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $roleId = $this->route('role') ? $this->route('role')->id : null;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles')->where(function ($query) use ($adminId) {
                    return $query->where('admin_id', $adminId);
                })->ignore($roleId),
                function ($attribute, $value, $fail) {
                    $restrictedNames = ['admin', 'super admin', 'superadmin'];
                    if (in_array(strtolower($value), $restrictedNames)) {
                        $fail('You cannot use this name. Please choose something different like Manager, staff etc.');
                    }
                },
            ],
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,name',
        ];
    }
}
