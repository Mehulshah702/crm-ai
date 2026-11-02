<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreNoteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type'      => 'required|in:note,chat,reminder',
            'content'   => 'nullable|string|max:5000',
            'file'      => 'nullable|file|max:20480',
            'remind_at' => 'nullable|date',
        ];
    }
}
