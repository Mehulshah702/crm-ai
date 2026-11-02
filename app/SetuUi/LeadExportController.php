<?php

namespace App\SetuUi;

use App\Models\Lead;
use App\SetuUi\Export\XlsxWriter as X;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Leads → Excel (.xlsx). Used by the pipeline list view ("Export" in the toolbar
 * exports the current filter; "Export" in the selection bar exports the ticked rows).
 * Same access rule as SetuCRM's own export: Lead::visibleTo($user).
 */
class LeadExportController extends Controller
{
    public function export(Request $request)
    {
        abort_unless($request->user()->can('pipeline.view'), 403);
        $ids = collect(preg_split('/[\s,]+/', (string) $request->input('ids')))
            ->map(fn ($v) => (int) $v)->filter()->unique()->take(20000)->values()->all();
        abort_if(! $ids, 422, 'No leads to export.');

        $leads = Lead::visibleTo($request->user())->whereIn('id', $ids)
            ->with(['contact.emails', 'contact.phones', 'contact.source', 'contact.contactType', 'contact.transport',
                'contact.brandings', 'contact.companies', 'assignee', 'stage', 'pipeline', 'source', 'tags'])
            ->get()->sortBy(fn ($l) => array_search($l->id, $ids))->values();

        $columns = [
            ['title' => 'Lead ID', 'type' => X::NUMBER], ['title' => 'Lead', 'type' => X::TEXT],
            ['title' => 'Pipeline', 'type' => X::TEXT], ['title' => 'Stage', 'type' => X::TEXT],
            ['title' => 'Priority', 'type' => X::TEXT], ['title' => 'Status', 'type' => X::TEXT],
            ['title' => 'Assigned to', 'type' => X::TEXT], ['title' => 'Value', 'type' => X::MONEY],
            ['title' => 'Contact', 'type' => X::TEXT], ['title' => 'Company', 'type' => X::TEXT],
            ['title' => 'Phone', 'type' => X::TEXT], ['title' => 'Other phones', 'type' => X::TEXT],
            ['title' => 'Email', 'type' => X::TEXT], ['title' => 'Other emails', 'type' => X::TEXT],
            ['title' => 'Contact type', 'type' => X::TEXT], ['title' => 'Source', 'type' => X::TEXT],
            ['title' => 'Tags', 'type' => X::TEXT],
            ['title' => 'City', 'type' => X::TEXT], ['title' => 'Taluka', 'type' => X::TEXT],
            ['title' => 'District', 'type' => X::TEXT], ['title' => 'State', 'type' => X::TEXT],
            ['title' => 'Country', 'type' => X::TEXT], ['title' => 'PIN code', 'type' => X::TEXT],
            ['title' => 'Transport', 'type' => X::TEXT], ['title' => 'Destination', 'type' => X::TEXT],
            ['title' => 'Branding', 'type' => X::TEXT],
            ['title' => 'Created', 'type' => X::DATE], ['title' => 'Updated', 'type' => X::DATE],
        ];
        $rows = $leads->map(function ($l) {
            $c = $l->contact;
            $phones = $c ? $c->phones->pluck('phone')->filter()->values() : collect();
            $emails = $c ? $c->emails->pluck('email')->filter()->values() : collect();
            $tz = config('app.timezone');

            return [
                $l->id, $l->title, optional($l->pipeline)->name, optional($l->stage)->name,
                $l->priority ? ucfirst($l->priority) : null, $l->status ? ucfirst($l->status) : null,
                optional($l->assignee)->name, $l->value !== null ? (float) $l->value : null,
                optional($c)->name, $c ? $c->companies->pluck('name')->filter()->unique()->implode(', ') : null,
                $phones->first(), $phones->slice(1)->implode(', '),
                $emails->first(), $emails->slice(1)->implode(', '),
                $c ? optional($c->contactType)->name : null,
                optional($l->source)->name ?: ($c ? optional($c->source)->name : null),
                $l->tags->pluck('name')->implode(', '),
                optional($c)->city, optional($c)->taluka, optional($c)->district, optional($c)->state,
                optional($c)->country, optional($c)->zip_code,
                $c ? optional($c->transport)->name : null, optional($c)->destination,
                $c ? $c->brandings->pluck('name')->implode(', ') : null,
                optional($l->created_at)->copy()?->setTimezone($tz), optional($l->updated_at)->copy()?->setTimezone($tz),
            ];
        });

        $pipeline = optional($leads->first()?->pipeline)->name ?: 'Leads';
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', $pipeline).'_leads_'.now()->format('Y-m-d_Hi').'.xlsx';
        $path = X::write($pipeline, $columns, $rows);

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
