<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeadRequest extends FormRequest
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
            'title'        => 'required|string|max:255',
            'pipeline_id'  => 'required|exists:pipelines,id',
            'stage_id'     => 'required|exists:pipleline_stages,id',
            'assigned_to'  => 'nullable|exists:users,id',
            'value'        => 'nullable|numeric|min:0',
            'contact_name' => 'required|string|max:255',
            'phones'       => 'nullable|array',
            'emails'       => 'nullable|array',
            'company_name' => 'nullable|string|max:255',
            'position'     => 'nullable|string|max:255',
            'pan_no'       => 'nullable|string|max:20',
            'adhaar_no'    => 'nullable|string|max:20',
            'source_id'    => 'nullable|exists:sources,id',
            'contact_type_id' => 'nullable|exists:contact_types,id',
            'contact_address' => 'nullable|string',
            'city'         => 'nullable|string|max:255',
            'taluka'       => 'nullable|string|max:255',
            'district'     => 'nullable|string|max:255',
            'state'        => 'nullable|string|max:255',
            'country'      => 'nullable|string|max:255',
            'zip_code'     => 'nullable|string|max:20',
            'transport_id' => 'nullable|exists:transports,id',
            'branding_ids' => 'nullable|array',
            'branding_ids.*' => 'exists:brandings,id',
            'destination'  => 'nullable|string|max:255',
            'company_website' => 'nullable|string|max:255',
            'company_city'    => 'nullable|string|max:255',
            'company_state'   => 'nullable|string|max:255',
            'company_country' => 'nullable|string|max:255',
            'company_zip_code' => 'nullable|string|max:20',
            'company_gst'     => 'nullable|string|max:50',
        ];
    }
}
