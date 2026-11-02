<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class WhatsappFollowUpSetupRequest extends FormRequest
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
            'title' => 'required|string|max:255',
            'steps' => 'required|array|min:1',
            'steps.*.delay' => 'required|integer|min:0',
            'steps.*.title' => 'required|string|max:255',
            'steps.*.priority' => 'required|string|in:urgent_high,very_high,high,medium,low,very_low',
            'steps.*.link' => 'nullable|string|max:255',
            'steps.*.description' => 'nullable|string',
            'steps.*.ai_notes' => 'nullable|string',
        ];
    }
}
