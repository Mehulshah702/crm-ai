<?php

namespace App\Exceptions;

use App\Models\Lead;
use Illuminate\Http\Request;

/**
 * Thrown when a lead would be created for a mobile number or email that
 * already belongs to a lead in the same project (any pipeline).
 */
class DuplicateLeadException extends \RuntimeException
{
    public function __construct(public Lead $existing, public string $matchedOn = 'mobile number or email')
    {
        $pipeline = $existing->pipeline()->withoutGlobalScopes()->first();
        $stage = $existing->stage;

        parent::__construct(sprintf(
            'Duplicate lead: this %s already belongs to lead #%d "%s" in %s › %s. A project cannot have two leads with the same mobile number or email.',
            $matchedOn,
            $existing->id,
            $existing->title,
            $pipeline->name ?? 'a pipeline',
            $stage->name ?? '-'
        ));
    }

    public function existingLeadUrl(): string
    {
        $pipeline = $this->existing->pipeline()->withoutGlobalScopes()->first();

        if ($pipeline && $pipeline->datasource_pipeline_id) {
            return route('admin.datasource.index', ['ds_pipeline_id' => $pipeline->datasource_pipeline_id, 'lead_id' => $this->existing->id]);
        }

        return route('admin.pipelines.index', [
            'pipeline_id' => $this->existing->pipeline_id,
            'lead_id' => $this->existing->id,
            'open_tab' => 'timeline',
        ]);
    }

    /** Laravel renders this when nothing above catches it. */
    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => $this->getMessage(),
                'duplicate_lead_id' => $this->existing->id,
                'duplicate_lead_url' => $this->existingLeadUrl(),
            ], 422);
        }

        return back()->withInput()->with('error', $this->getMessage())->withErrors(['duplicate' => $this->getMessage()]);
    }
}
