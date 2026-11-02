<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StageSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->user()->can('pipeline.stage.update');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lead_limit' => 'nullable|integer|min:1',
            'followup_type' => 'required|in:call,whatsapp',
            'use_default' => 'boolean',
            'template_id' => 'required_if:use_default,1|nullable|string',
            'custom_template_name' => 'required_if:use_default,0|nullable|string|max:255',
            'steps' => [
                'required_if:use_default,0',
                'nullable',
                'array',
                function ($attribute, $value, $fail) {
                    if (is_array($value)) {
                        $lastOffset = -1;
                        foreach ($value as $index => $step) {
                            $currentOffset = (int)($step['day_offset'] ?? 0);
                            if ($currentOffset < $lastOffset) {
                                $fail('Step Day Offsets must be in ascending order. Step ' . ($index + 1) . ' has a smaller offset than the previous step.');
                            }
                            $lastOffset = $currentOffset;
                        }
                    }
                }
            ],
            'steps.*.day_offset' => 'required_with:steps|integer|min:0',
            'steps.*.title' => 'required_with:steps|string|max:255',
            'steps.*.description' => 'nullable|string',
            'steps.*.ai_notes' => 'nullable|string',
            'steps.*.priority' => 'required_with:steps|string',
            'steps.*.link' => 'nullable|string|max:255',
            'mode' => 'nullable|in:replace,add,merge',
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function attributes(): array
    {
        $attributes = [
            'lead_limit' => 'Lead Limit',
            'followup_type' => 'Followup Type',
            'use_default' => 'Use Default Template',
            'template_id' => 'Followup Template',
            'custom_template_name' => 'Followup Template Name',
        ];

        if ($this->has('steps') && is_array($this->steps)) {
            foreach ($this->steps as $index => $step) {
                $num = $index + 1;
                $attributes["steps.{$index}.day_offset"] = "Step {$num} Day Offset";
                $attributes["steps.{$index}.title"] = "Step {$num} Title";
                $attributes["steps.{$index}.priority"] = "Step {$num} Priority";
                $attributes["steps.{$index}.description"] = "Step {$num} Description";
                $attributes["steps.{$index}.ai_notes"] = "Step {$num} AI Notes";
                $attributes["steps.{$index}.link"] = "Step {$num} Link";
            }
        }

        return $attributes;
    }
}
