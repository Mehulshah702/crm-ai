<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Manual call follow-ups — scheduled by hand for a chosen lead, day and
 * priority, on top of the automatic stage-based schedule. Each one is an
 * ordinary `followups` row (type "call", is_manual = 1), so it shows on its
 * day in "Today's Call Follow-ups", the follow-up calendar and the lead's
 * Followups tab, and is completed the same way (or automatically when a
 * connected call is recorded).
 */
class ManualCallFollowupController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()->can('lead.view'), 403);
        $user = auth()->user();

        $show = $request->input('show', 'upcoming');   // upcoming | past | all

        $query = Followup::with(['lead.contact.phones', 'lead.pipeline', 'lead.stage', 'creator'])
            ->where('type', 'call')
            ->where('is_manual', true)
            ->whereHas('lead', fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo($user));

        if ($show === 'upcoming') {
            $query->whereIn('status', ['pending', 'in_progress'])->orderBy('followup_date');
        } elseif ($show === 'past') {
            $query->whereNotIn('status', ['pending', 'in_progress'])->orderByDesc('followup_date');
        } else {
            $query->orderByDesc('followup_date');
        }

        $followups = $query->paginate(25)->withQueryString();
        $priorities = Lead::PRIORITIES;

        return view('admin.followup.manual.index', compact('followups', 'priorities', 'show'));
    }

    /** Lead picker: GET ?q= → leads the user can see, by title, contact name, phone or email. */
    public function searchLeads(Request $request)
    {
        abort_unless(auth()->user()->can('lead.view'), 403);
        $q = trim((string) $request->input('q', ''));
        $digits = preg_replace('/\D+/', '', $q);

        $leads = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo(auth()->user())
            ->with(['contact.phones', 'pipeline', 'stage'])
            ->when($q !== '', function ($query) use ($q, $digits) {
                $query->where(function ($w) use ($q, $digits) {
                    $w->where('title', 'like', "%{$q}%")
                        ->orWhere('id', ctype_digit($q) ? (int) $q : 0)
                        ->orWhereHas('contact', function ($c) use ($q, $digits) {
                            $c->where('name', 'like', "%{$q}%")
                                ->orWhereHas('emails', fn ($e) => $e->where('email', 'like', "%{$q}%"));
                            if (strlen($digits) >= 4) {
                                $c->orWhereHas('phones', fn ($p) => $p->whereRaw(
                                    "REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ['%'.$digits.'%']
                                ));
                            }
                        });
                });
            })
            ->latest('id')
            ->limit(20)
            ->get();

        return response()->json([
            'results' => $leads->map(fn (Lead $l) => [
                'id' => $l->id,
                'text' => '#'.$l->id.' · '.($l->contact->name ?? $l->title)
                    .(($p = $l->contact?->phones->first()?->phone) ? ' · '.$p : '')
                    .' — '.($l->pipeline->name ?? '').' › '.($l->stage->name ?? ''),
            ])->values(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('lead.view'), 403);

        $data = $request->validate([
            'lead_id' => 'required|integer',
            'date' => 'required|date|after_or_equal:today',
            'time' => 'nullable|date_format:H:i',
            'priority' => 'required|in:'.implode(',', Lead::PRIORITIES),
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
        ]);

        $lead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo(auth()->user())->whereKey($data['lead_id'])->first();
        if (! $lead) {
            return $this->fail($request, 'That lead was not found or you cannot access it.');
        }

        $when = Carbon::parse($data['date'].' '.($data['time'] ?? '10:00'));

        $followup = Followup::create([
            'lead_id' => $lead->id,
            'stage_id' => $lead->stage_id,
            'type' => 'call',
            'followup_date' => $when,
            'title' => ($data['title'] ?? null) ?: 'Manual call',
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'],
            'status' => $when->isToday() ? 'in_progress' : 'pending',
            'is_manual' => true,
            'created_by' => auth()->id(),
        ]);

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'followup_scheduled',
            'description' => 'Manual call follow-up scheduled for '.$when->format('d M Y, h:i A').' ('.str_replace('_', ' ', $data['priority']).' priority)',
            'meta' => ['followup_id' => $followup->id, 'manual' => true],
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'followup_id' => $followup->id, 'message' => 'Call follow-up scheduled.']);
        }

        return redirect()->route('admin.followup.manual.index')->with('success', 'Call follow-up scheduled for '.$when->format('d M Y').'.');
    }

    public function destroy(Request $request, Followup $followup)
    {
        abort_unless(auth()->user()->can('lead.view'), 403);
        abort_unless($followup->is_manual && Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo(auth()->user())->whereKey($followup->lead_id)->exists(), 403);

        if (in_array($followup->status, ['pending', 'in_progress'], true)) {
            $followup->update(['status' => 'cancelled']);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Call follow-up cancelled.');
    }

    private function fail(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        return back()->withInput()->withErrors(['lead_id' => $message]);
    }
}
