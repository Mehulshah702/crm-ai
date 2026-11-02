<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $id = $this->route('connect_website') ? $this->route('connect_website')->id : null;

        return [
            'url' => [
                'required',
                'string',
                'max:500',
                'url',
                'regex:/[?&]company_id=\d+(?:&|$)/',
                Rule::unique('connect_websites', 'url')
                    ->where('admin_id', $adminId)
                    ->whereNull('deleted_at')
                    ->ignore($id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'url.required' => 'Email Marketing URL is required.',
            'url.url'      => 'Please enter a valid URL (including http:// or https://).',
            'url.regex'    => 'The URL must include a numeric company_id query parameter (e.g. http://127.0.0.1:81/api/templates/?company_id=1).',
            'url.unique'   => 'This Email Marketing URL is already added.',
        ];
    }
}
