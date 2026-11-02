<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BulkActionLeadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The list view sends a "select all" as one comma-joined field so a large
     * selection cannot be truncated by PHP's max_input_vars; other callers still
     * post a plain array. Normalise both to an array of unique integer ids.
     */
    protected function prepareForValidation(): void
    {
        $ids = $this->input('lead_ids');

        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }

        if (is_array($ids)) {
            $ids = array_values(array_unique(array_filter(array_map(
                fn($id) => (int) trim((string) $id),
                $ids
            ))));

            $this->merge(['lead_ids' => $ids]);
        }
    }

    public function rules(): array
    {
        return [
            'action'      => 'required|in:done,reassign,change_stage,change_pipeline,delete,lost',
            // No per-id `exists` rule: that runs one query per lead and a bulk
            // selection can be thousands. The controller scopes the ids through
            // Lead::visibleTo(), which drops unknown/out-of-tenant ids anyway.
            'lead_ids'    => 'required|array|min:1',
            'lead_ids.*'  => 'integer',
            // Existence is checked in the controller, scoped to the tenant —
            // a bare `exists` would accept another company's user or stage.
            'assigned_to' => 'required_if:action,reassign|nullable|integer',
            'stage_id'    => 'required_if:action,change_stage,change_pipeline|nullable|integer',
            'pipeline_id' => 'required_if:action,change_pipeline|nullable|integer',
        ];
    }
}
