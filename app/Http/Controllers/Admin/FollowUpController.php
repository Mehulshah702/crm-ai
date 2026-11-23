<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CallFollowupType;
use App\Models\CallFollowupTemplate;
use App\Models\CallFollowupTemplateItem;
use App\Models\WhatsappFollowupTemplate;
use App\Models\WhatsappFollowupTemplateItem;
use App\Models\Pipeline;
use App\Models\StageFollowupSetting;
use App\Http\Requests\Admin\FollowUpTypeRequest;
use App\Http\Requests\Admin\FollowUpSetupRequest;
use App\Http\Requests\Admin\WhatsappFollowUpSetupRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

use App\Models\Lead;
use App\Models\Followup;
use App\Models\LeadHistory;
use App\Models\FormulaRule;
use App\Models\FollowupReport;
use App\Events\FollowupCompleted;
use App\Events\TemplateCreated;
use Illuminate\Support\Facades\Log;

class FollowUpController extends Controller
{
    public function getLeadFeed()
    {
        $user = auth()->user();
        // Filter followups based on lead visibility rules
        $followups = \App\Models\Followup::select('id', 'followup_date')
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->whereHas('lead', function ($q) use ($user) {
                $q->visibleTo($user);
            })
            ->get()
            // The calendar reads day and time straight off this string. The
            // datetime cast would serialise it as UTC, shifting every pill by
            // the app's offset and anything before 05:30 IST onto the day before.
            ->map(fn ($f) => ['id' => $f->id, 'followup_date' => $f->followup_date->format('Y-m-d H:i:s')]);

        return view('admin.followup.scheduled', compact('followups'));
    }

    public function getLeadFollowupFeed(Request $request, $id)
    {
        $followups = \App\Models\Followup::where('lead_id', $id)
            ->with(['lead', 'creator'])
            ->latest()
            ->get();

        $adminId = auth()->user()->admin_id ?? auth()->id();
        $followupTypes = CallFollowupType::where('admin_id', $adminId)->get();

        // Lead Panel AJAX explicitly sets Accept: application/json
        // Followup Modal AJAX uses default jQuery Accept (which includes HTML)
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'followups' => $followups,
                'followupTypes' => $followupTypes
            ]);
        }

        return view('admin.followup.partials.feed_modal', compact('followups', 'followupTypes'));
    }

    /**
     * Paginated followups for the lead panel's Followups tab. A lead can have
     * thousands of followups, so the tab pulls one page (30) at a time instead of
     * the full set the main feed loads. Ordered by the same sequence the activity
     * feed uses — terminal statuses by when they were acted on (updated_at),
     * everything else by when it was scheduled (created_at) — newest first, so
     * page 1 is the most recent; the client reverses each page for display.
     */
    public function getLeadFollowupsPaged(Request $request, $id)
    {
        $perPage = 30;
        $page    = max(1, (int) $request->input('page', 1));

        $orderExpr = "CASE WHEN status IN ('completed','cancelled','rescheduled') THEN updated_at ELSE created_at END";

        $paginator = \App\Models\Followup::where('lead_id', $id)
            ->with('creator')
            ->orderByRaw($orderExpr . ' DESC')
            ->orderBy('id', 'desc')   // stable tie-break within the same instant
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success'   => true,
            'followups' => $paginator->items(),
            'page'      => $paginator->currentPage(),
            'has_more'  => $paginator->hasMorePages(),
            'total'     => $paginator->total(),
        ]);
    }

    public function getScheduledData(Request $request)
    {
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $isAdmin = ($user->id === $adminId);
        $date = $request->date;

        $query = \App\Models\Followup::with(['lead.contact', 'lead.pipeline'])
            ->whereDate('followup_date', $date);

        if (\Carbon\Carbon::parse($date)->isToday()) {
            $query->where('status', 'in_progress');
        } else {
            $query->whereNotIn('status', ['cancelled', 'completed']);
        }

        $followups = $query->whereHas('lead', function ($q) use ($user) {
            $q->visibleTo($user);
        })
            ->get();

        return response()->json([
            'success' => true,
            'data' => $followups
        ]);
    }

    public function todayFollowups(Request $request)
    {
        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $isAdmin = ($user->id === $adminId);

        $today = $request->input('date', now()->toDateString());

        $type = $request->input('type');

        $query = \App\Models\Followup::with(['lead.contact', 'lead.pipeline', 'stage'])
            ->whereDate('followup_date', $today);

        if ($type) {
            $query->where('type', $type);
        }

        if (\Carbon\Carbon::parse($today)->isToday()) {
            $query->where('status', 'in_progress');
        } else {
            $query->whereNotIn('status', ['cancelled', 'completed']);
        }

        // Data Source leads (opened from the Data Source page) are called too.
        $followups = $query->whereHas('lead', function ($q) use ($user) {
            $q->withoutGlobalScope(\App\Models\Lead::DATASOURCE_SCOPE)->visibleTo($user);
        })
            ->orderBy('followup_date', 'asc')
            ->get()
            ->map(function ($f) {
            $lead = $f->lead;
            $contactName = $lead && $lead->contact ? $lead->contact->name : ($lead->title ?? 'Lead');
            $date = \Carbon\Carbon::parse($f->followup_date);
            $status = $f->status;
            $badge = 'today';
            if ($status === 'completed') {
                $badge = 'completed';
            }
            elseif ($date->isPast() && !$date->isToday()) {
                $badge = 'overdue';
            }

            return [
            'id' => $f->id,
            'lead_id' => $f->lead_id,
            'pipeline_id' => $lead && $lead->pipeline ? $lead->pipeline->id : null,
            // Data Source leads open on the Data Source page, not a pipeline board.
            'url' => $lead && $lead->pipeline && $lead->pipeline->datasource_pipeline_id
                ? route('admin.datasource.index', ['ds_pipeline_id' => $lead->pipeline->datasource_pipeline_id, 'lead_id' => $lead->id])
                : null,
            'pipeline_name' => $lead && $lead->pipeline ? $lead->pipeline->name : null,
            'stage_name' => $f->stage->name ?? null,
            'contact_name' => $contactName,
            'lead_title' => $lead->title ?? null,
            'title' => $f->title ?? 'Follow-up',
            'description' => $f->description,
            'type' => $f->type,
            'time' => $date->format('g:i A'),
            'status' => $status,
            'badge' => $badge,
            'priority' => $f->priority ?? ($lead->priority ?? null),
            'lead_value' => $lead->value ?? 0,
            'initials' => collect(explode(' ', trim($contactName)))
            ->filter()
            ->take(2)
            ->map(fn($p) => strtoupper(substr($p, 0, 1)))
            ->implode(''),
            ];
        })
            ->sortBy(function ($f) {
            $order = ['urgent_high' => 0, 'very_high' => 1, 'high' => 2, 'medium' => 3, 'low' => 4, 'very_low' => 5];
            return $order[$f['priority']] ?? 6;
        })
            ->values();

        return response()->json([
            'success' => true,
            'count' => $followups->count(),
            'followups' => $followups,
        ]);
    }

    public function type()
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $types = CallFollowupType::where('admin_id', $adminId)->latest()->get();
        return view('admin.followup.type.index', compact('types'));
    }

    public function type_create()
    {
        return view('admin.followup.type.create');
    }

    public function type_store(FollowUpTypeRequest $request)
    {
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        CallFollowupType::create([
            'name' => $request->name,
            'created_by' => $currentUser->id,
            'admin_id' => $adminId,
        ]);

        return redirect()->route('admin.followup.type')->with('success', 'Followup type created successfully.');
    }

    public function type_edit($id)
    {
        $type = CallFollowupType::findOrFail($id);
        return view('admin.followup.type.edit', compact('type'));
    }

    public function type_update(FollowUpTypeRequest $request, $id)
    {
        $type = CallFollowupType::findOrFail($id);

        $type->update([
            'name' => $request->name,
        ]);

        return redirect()->route('admin.followup.type')->with('success', 'Followup type updated successfully.');
    }

    public function type_destroy($id)
    {
        $type = CallFollowupType::findOrFail($id);
        $type->delete();

        return redirect()->route('admin.followup.type')->with('success', 'Followup type deleted successfully.');
    }

    public function complete(Request $request, Followup $followup)
    {
        $hasNextDate = !empty($request->next_followup_date);

        // If a next date is supplied, the original followup is effectively
        // rescheduled (a new one will be created below). Otherwise, it is completed.
        $followup->update([
            'status'       => $hasNextDate ? 'rescheduled' : 'completed',
            'completed_at' => now(),
            'description'  => $request->result ?: $followup->description,
        ]);

        // Store the report outcome. channel/reported_at are denormalised off the
        // followup so this row reads the same as a manually logged report.
        FollowupReport::create([
            'followup_id' => $followup->id,
            'lead_id' => $followup->lead_id,
            'outcome_type' => $request->followup_type, // The dynamic outcome selected in UI
            'channel' => $followup->type,
            'source' => FollowupReport::SOURCE_FOLLOWUP,
            'report_note' => $request->result,
            'reported_at' => now(),
            'created_by' => auth()->id(),
        ]);

        // If a next date is provided, create a new followup
        if ($hasNextDate) {
            $nextDate = \Carbon\Carbon::parse($request->next_followup_date);
            Followup::create([
                'lead_id' => $followup->lead_id,
                'title' => $followup->title,
                'description' => $followup->description,
                'ai_notes' => $followup->ai_notes,
                'type' => $followup->type,
                'followup_date' => $nextDate,
                'status' => $nextDate->isToday() ? 'in_progress' : 'pending',
                'parent_followup_id' => $followup->id,
                'created_by' => auth()->id(),
                'stage_id' => $followup->stage_id,
            ]);
        }

        LeadHistory::create([
            'lead_id' => $followup->lead_id,
            'user_id' => auth()->id(),
            'action' => 'Follow-up Completed',
            'description' => "Follow-up completed: " . ($followup->title ?: $followup->type) . " - Outcome: " . ($request->followup_type ?: 'None') . " - Result: " . ($request->result ?: 'No result added')
        ]);

        event(new FollowupCompleted($followup, $request->followup_type));

        return response()->json(['success' => true]);
    }

    public function destroy(Followup $followup)
    {
        $followup->delete();
        return response()->json(['success' => true]);
    }

    public function reschedule(Request $request, Followup $followup)
    {
        if ($request->has('date')) {
            $newDate = \Carbon\Carbon::parse($request->date);
        } else {
            $days = (int) $request->days;
            $newDate = now()->addDays($days);
        }

        // Mark the original as rescheduled and create a fresh followup
        // for the new date, linked via parent_followup_id (per schema).
        $followup->update([
            'status'       => 'rescheduled',
            'completed_at' => now(),
        ]);

        $new = Followup::create([
            'lead_id'            => $followup->lead_id,
            'stage_id'           => $followup->stage_id,
            'type'               => $followup->type,
            'followup_date'      => $newDate,
            'title'              => $followup->title,
            'description'        => $followup->description,
            'ai_notes'           => $followup->ai_notes,
            'link'               => $followup->link,
            'priority'           => $followup->priority,
            'status'             => $newDate->isToday() ? 'in_progress' : 'pending',
            'parent_followup_id' => $followup->id,
            'created_by'         => auth()->id(),
        ]);

        LeadHistory::create([
            'lead_id'     => $followup->lead_id,
            'user_id'     => auth()->id(),
            'action'      => 'Follow-up Rescheduled',
            'description' => 'Follow-up rescheduled to ' . $newDate->format('j M Y g:i A'),
        ]);

        return response()->json([
            'success'  => true,
            'new_date' => $newDate->format('j M Y'),
            'followup' => $new,
        ]);
    }

    public function updateType(Request $request, Followup $followup)
    {
        $followup->update(['type' => $request->type]);
        return response()->json(['success' => true]);
    }

    public function setup()
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $templates = CallFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->latest()->get();
        return view('admin.followup.setup.index', compact('templates'));
    }

    public function setup_create()
    {
        return view('admin.followup.setup.setup_create');
    }
    public function setup_store(FollowUpSetupRequest $request)
    {
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        DB::beginTransaction();
        try {
            $template = CallFollowupTemplate::create([
                'name' => $request->title,
                'is_default' => true, // Per user requirement "checked and disabled"
                'created_by' => $currentUser->id,
                'admin_id' => $adminId,
            ]);

            foreach ($request->steps as $step) {
                CallFollowupTemplateItem::create([
                    'call_followup_template_id' => $template->id,
                    'day_offset' => $step['delay'],
                    'title' => $step['title'],
                    'priority' => $step['priority'],
                    'description' => $step['description'] ?? null,
                    'ai_notes' => $step['ai_notes'] ?? null,
                ]);
            }

            DB::commit();
            return redirect()->route('admin.followup.setup')->with('success', 'Followup setup saved successfully.');
        }
        catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to save followup setup: ' . $e->getMessage()])->withInput();
        }
    }


    public function setup_edit($id)
    {
        $template = CallFollowupTemplate::with('items')->findOrFail($id);
        return view('admin.followup.setup.setup_edit', compact('template'));
    }

    public function setup_update(FollowUpSetupRequest $request, $id)
    {
        $template = CallFollowupTemplate::findOrFail($id);
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        DB::beginTransaction();
        try {
            $template->update([
                'name' => $request->title,
            ]);

            // Simple approach: delete existing items and recreate
            $template->items()->delete();

            foreach ($request->steps as $step) {
                CallFollowupTemplateItem::create([
                    'call_followup_template_id' => $template->id,
                    'day_offset' => $step['delay'],
                    'title' => $step['title'],
                    'priority' => $step['priority'],
                    'description' => $step['description'] ?? null,
                    'ai_notes' => $step['ai_notes'] ?? null,
                ]);
            }

            DB::commit();

            // Trigger automation for leads in all stages using this default template
            $settings = StageFollowupSetting::where('call_followup_template_id', $template->id)->get();
            foreach ($settings as $setting) {
                event(new TemplateCreated($setting, 'call', $request->sync_mode ?? 'replace'));
            }

            return redirect()->route('admin.followup.setup')->with('success', 'Followup setup updated successfully.');
        }
        catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to update followup setup: ' . $e->getMessage()])->withInput();
        }
    }

    public function setup_destroy($id)
    {
        $template = CallFollowupTemplate::findOrFail($id);

        $settings = StageFollowupSetting::where('call_followup_template_id', $template->id)->get();
        foreach ($settings as $setting) {
            $leads = \App\Models\Lead::where('stage_id', $setting->stage_id)->pluck('id');
            \App\Models\Followup::whereIn('lead_id', $leads)
                ->where('type', 'call')
                ->whereIn('status', ['pending', 'in_progress'])
                ->delete();
        }

        $template->delete(); // Items will be deleted via cascadeOnDelete in migration

        return redirect()->route('admin.followup.setup')->with('success', 'Followup setup deleted successfully.');
    }

    public function whatsapp_setup()
    {
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $templates = WhatsappFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->latest()->get();
        return view('admin.followup.whatsapp.setup', compact('templates'));
    }

    public function whatsapp_setup_create()
    {
        return view('admin.followup.whatsapp.setup_create');
    }

    public function whatsapp_setup_store(WhatsappFollowUpSetupRequest $request)
    {
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        DB::beginTransaction();
        try {
            $template = WhatsappFollowupTemplate::create([
                'name' => $request->title,
                'is_default' => true,
                'created_by' => $currentUser->id,
                'admin_id' => $adminId,
            ]);

            foreach ($request->steps as $step) {
                WhatsappFollowupTemplateItem::create([
                    'whatsapp_followup_template_id' => $template->id,
                    'day_offset' => $step['delay'],
                    'title' => $step['title'],
                    'priority' => $step['priority'],
                    'link' => $step['link'] ?? null,
                    'description' => $step['description'] ?? null,
                    'ai_notes' => $step['ai_notes'] ?? null,
                ]);
            }

            DB::commit();
            return redirect()->route('admin.whatsapp.followup.setup')->with('success', 'Whatsapp followup setup saved successfully.');
        }
        catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to save whatsapp followup setup: ' . $e->getMessage()])->withInput();
        }
    }

    public function whatsapp_setup_edit($id)
    {
        $template = WhatsappFollowupTemplate::with('items')->findOrFail($id);
        return view('admin.followup.whatsapp.setup_edit', compact('template'));
    }

    public function whatsapp_setup_update(WhatsappFollowUpSetupRequest $request, $id)
    {
        $template = WhatsappFollowupTemplate::findOrFail($id);
        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        DB::beginTransaction();
        try {
            $template->update([
                'name' => $request->title,
            ]);

            $template->items()->delete();

            foreach ($request->steps as $step) {
                WhatsappFollowupTemplateItem::create([
                    'whatsapp_followup_template_id' => $template->id,
                    'day_offset' => $step['delay'],
                    'title' => $step['title'],
                    'priority' => $step['priority'],
                    'link' => $step['link'] ?? null,
                    'description' => $step['description'] ?? null,
                    'ai_notes' => $step['ai_notes'] ?? null,
                ]);
            }

            DB::commit();

            // Trigger automation for leads in all stages using this default template
            $settings = StageFollowupSetting::where('whatsapp_followup_template_id', $template->id)->get();
            foreach ($settings as $setting) {
                event(new TemplateCreated($setting, 'whatsapp', $request->sync_mode ?? 'replace'));
            }

            return redirect()->route('admin.whatsapp.followup.setup')->with('success', 'Whatsapp followup setup updated successfully.');
        }
        catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Failed to update whatsapp followup setup: ' . $e->getMessage()])->withInput();
        }
    }

    public function whatsapp_setup_destroy($id)
    {
        $template = WhatsappFollowupTemplate::findOrFail($id);

        $settings = StageFollowupSetting::where('whatsapp_followup_template_id', $template->id)->get();
        foreach ($settings as $setting) {
            $leads = \App\Models\Lead::where('stage_id', $setting->stage_id)->pluck('id');
            \App\Models\Followup::whereIn('lead_id', $leads)
                ->where('type', 'whatsapp')
                ->whereIn('status', ['pending', 'in_progress'])
                ->delete();
        }

        $template->delete();

        return redirect()->route('admin.whatsapp.followup.setup')->with('success', 'Whatsapp followup setup deleted successfully.');
    }

}
