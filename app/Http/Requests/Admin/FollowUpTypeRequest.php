<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FollowUpTypeRequest extends FormRequest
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
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $typeId = $this->route('type');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('call_followup_types', 'name')
                    ->ignore($typeId)
                    ->where('admin_id', $adminId)
            ]
        ];
    }
}
