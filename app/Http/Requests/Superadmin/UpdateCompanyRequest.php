<?php

namespace App\Http\Requests\Superadmin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $this->route('company'),
            'phone' => 'nullable|string|max:20|unique:users,phone,' . $this->route('company'),
            'helper_token' => 'nullable|string|max:255',
            'password' => 'nullable|string|min:8|confirmed',
            'created_by' => 'required|exists:users,id',
        ];
    }
}
