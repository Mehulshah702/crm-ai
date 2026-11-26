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

        $query = \App\Models\Followup::with(['lead.contact.phones', 'lead.pipeline', 'lead.assignee:id,name', 'assignee:id,name', 'stage']);

        if ($type) {
            $query->where('type', $type);
        }

        if (\Carbon\Carbon::parse($today)->isToday()) {
            // Today's active follow-ups, and every earlier one that is still open: it was due before today and nobody
            // has called (or messaged) yet. The nightly job turns those into "missed" and books today's copy, but a
            // follow-up must not disappear from the list because that job has not run (or has not run yet tonight).
            // Leads in a paused pipeline are on holiday: their follow-ups stay frozen and out of the list.
            $paused = \App\Models\Pipeline::pausedIds();
            $query->where(function ($q) use ($today, $paused) {
                $q->where(fn ($t) => $t->whereDate('followup_date', $today)->where('status', 'in_progress'))
                    ->orWhere(function ($o) use ($today, $paused) {
                        $o->whereDate('followup_date', '<', $today)->whereIn('status', \App\Models\Followup::OPEN);
                        if ($paused) {
                            $o->whereNotIn('lead_id', \App\Models\Lead::withTrashed()->whereIn('pipeline_id', $paused)->select('id'));
                        }
                    });
            });
        } else {
            $query->whereDate('followup_date', $today)->whereNotIn('status', ['cancelled', 'completed']);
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
            // The day it was due, for the ones from before today ("overdue"): the card says since when.
            'date' => $date->format('j M'),
            'overdue' => $badge === 'overdue',
            'status' => $status,
            'badge' => $badge,
            'priority' => $f->priority ?? ($lead->priority ?? null),
            // Who it is for, and whether a rule booked it (app/CallFollowups).
            'assignee_name' => ($f->assignee ?? ($lead ? $lead->assignee : null))->name ?? null,
            'assign_reason' => $f->assign_reason,
            'auto' => in_array($f->source, [\App\Models\Followup::SOURCE_RULE, \App\Models\Followup::SOURCE_RETRY], true),
            'attempt_no' => $f->attempt_no,
            // For a WhatsApp follow-up: the text to send (rule-made ones only) and the number to send it to.
            'message' => $f->whatsappMessage(),
            'phone' => $f->type === 'whatsapp' ? $lead?->contact?->phones->first()?->phone : null,
            'lead_value' => $lead->value ?? 0,
            // mb_*: a name that starts with a Hindi / Gujarati letter or an emoji is several bytes long, and cutting
            // it with substr() leaves invalid UTF-8, which makes json_encode (and so the whole list) fail.
            'initials' => collect(explode(' ', trim($contactName)))
            ->filter()
            ->take(2)
            ->map(fn($p) => mb_strtoupper(mb_substr($p, 0, 1)))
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
        // A next date reschedules (a new follow-up is booked); without one the follow-up is completed.
        $nextDate = !empty($request->next_followup_date) ? \Carbon\Carbon::parse($request->next_followup_date) : null;

        app(\App\Services\FollowupCompletion::class)->complete(
            $followup,
            $request->followup_type,
            $request->result,
            $nextDate,
            auth()->id()
        );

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

        $new = app(\App\Services\FollowupCompletion::class)->bookNext($followup, $newDate, auth()->id());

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
                ->stageLadder()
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
                ->stageLadder()
                ->where('type', 'whatsapp')
                ->whereIn('status', ['pending', 'in_progress'])
                ->delete();
        }

        $template->delete();

        return redirect()->route('admin.whatsapp.followup.setup')->with('success', 'Whatsapp followup setup deleted successfully.');
    }

}
