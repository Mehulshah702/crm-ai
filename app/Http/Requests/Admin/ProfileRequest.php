<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    /**
     * A website's main address: scheme + host (+ optional port), nothing after.
     * Mirrored by the live check in admin/profile.blade.php — keep them in step.
     */
    public const DOMAIN_PATTERN = '#^https?://([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z0-9-]{2,}(:\d{1,5})?$#i';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Copying from the address bar leaves a trailing slash after the host;
     * drop it. Hosts are case-insensitive, so store one spelling.
     */
    protected function prepareForValidation(): void
    {
        $domain = $this->input('domain');

        if (!is_string($domain)) {
            return; // left as-is for the 'string' rule to reject
        }

        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^(https?://[^/?\#]+)/+$#', '$1', $domain);

        $this->merge(['domain' => $domain !== '' ? $domain : null]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = auth()->user();
        
        return [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'phone' => 'nullable|string|max:20',
            // Tracking links are built on the workspace owner's domain; employees inherit it.
            'domain' => $user->admin_id === null ? ['bail', 'required', 'string', 'max:255', $this->domainFormat(...)] : 'exclude',
            'password' => 'nullable|string|min:8',
            'profile_pic' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:min_width=50,min_height=50,max_width=5000,max_height=5000',
        ];
    }

    public function messages(): array
    {
        return [
            'domain.required' => 'The website domain is required. Tracking links are built from it.',
            'profile_pic.image' => 'The profile picture must be an image.',
            'profile_pic.mimes' => 'The profile picture must be a file of type: jpg, jpeg, png, webp.',
            'profile_pic.max' => 'The profile picture may not be greater than 2MB.',
            'profile_pic.dimensions' => 'The profile picture has invalid image dimensions.',
        ];
    }

    /**
     * Says what is wrong with the format, not just that it is wrong — the
     * usual mistakes are a missing scheme and pasting a product-page URL.
     */
    private function domainFormat(string $attribute, mixed $value, \Closure $fail): void
    {
        if (!preg_match('#^https?://#i', $value)) {
            $fail('Start the URL with https://, e.g. https://example.com');
        } elseif (preg_match('#^https?://[^/?\#]+[/?\#]#i', $value)) {
            $fail('Enter only the main website address, without any page path, e.g. https://example.com');
        } elseif (!preg_match(self::DOMAIN_PATTERN, $value)) {
            $fail('Enter a valid website URL in the format https://example.com');
        }
    }
}
