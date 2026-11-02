<?php

namespace App\Http\Requests\Superadmin;

use Illuminate\Foundation\Http\FormRequest;

class ProfileRequest extends FormRequest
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
            'email' => 'required|string|email|max:255|unique:users,email,' . $this->user()->id,
            'phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:8|confirmed',
            'profile_pic' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:min_width=50,min_height=50,max_width=5000,max_height=5000',
        ];
    }

    public function messages(): array
    {
        return [
            'profile_pic.image' => 'The profile picture must be an image.',
            'profile_pic.mimes' => 'The profile picture must be a file of type: jpg, jpeg, png, webp.',
            'profile_pic.max' => 'The profile picture may not be greater than 2MB.',
            'profile_pic.dimensions' => 'The profile picture has invalid image dimensions.',
        ];
    }
}
