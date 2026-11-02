<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class PipelineRequest extends FormRequest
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
        $pipelineId = $this->route('pipeline') ? $this->route('pipeline')->id : null;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:pipelines,name,' . $pipelineId . ',id,admin_id,' . $adminId,
            ],
            'stages' => 'nullable|array',
            'stages.*' => 'required|string|max:255',
            'responsibles' => 'nullable|array',
            'responsibles.*' => 'integer|exists:users,id',
            'is_master' => 'nullable|boolean',
        ];
    }
}
