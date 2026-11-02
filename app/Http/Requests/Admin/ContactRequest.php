<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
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
            'pan_no' => 'nullable|string|max:20',
            'adhaar_no' => 'nullable|string|max:20',
            'source_id' => 'nullable|exists:sources,id',
            'contact_type_id' => 'nullable|exists:contact_types,id',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:255',
            'taluka' => 'nullable|string|max:255',
            'district' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'zip_code' => 'nullable|string|max:20',
            'transport_id' => 'nullable|exists:transports,id',
            'branding_ids' => 'nullable|array',
            'branding_ids.*' => 'exists:brandings,id',
            'destination' => 'nullable|string|max:255',
            'companies' => 'nullable|array',
            'companies.*.name' => 'required|string|max:255',
            'companies.*.address' => 'nullable|string|max:500',
            'companies.*.city' => 'nullable|string|max:255',
            'companies.*.state' => 'nullable|string|max:255',
            'companies.*.country' => 'nullable|string|max:255',
            'companies.*.zip_code' => 'nullable|string|max:20',
            'companies.*.gst_no' => 'nullable|string|max:50',
            'companies.*.website' => 'nullable|url|max:255',
            'companies.*.position' => 'nullable|string|max:255',
            'companies.*.emails' => 'nullable|array',
            'companies.*.emails.*' => 'nullable|email|max:255',
            'companies.*.email_types' => 'nullable|array',
            'companies.*.phones' => 'nullable|array',
            'companies.*.phones.*' => 'nullable|string|max:20',
            'companies.*.phone_types' => 'nullable|array',
            'emails' => 'nullable|array',
            'emails.*' => 'nullable|email|max:255',
            'email_type' => 'nullable|array',
            'email_type.*' => 'nullable|string|max:50',
            'phones' => 'nullable|array',
            'phones.*' => 'nullable|string|max:20',
            'phone_type' => 'nullable|array',
            'phone_type.*' => 'nullable|string|max:50',
            'lead_title' => 'nullable|string|max:255',
            'lead_assigned_to' => 'nullable|exists:users,id',
            'lead_pipeline_id' => 'nullable|exists:pipelines,id',
            'lead_stage_id' => 'nullable|exists:pipleline_stages,id',
            'lead_value' => 'nullable|numeric|min:0',
        ];
    }
}
