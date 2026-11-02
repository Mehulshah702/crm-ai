<?php

namespace App\SetuUi;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class UiStyleController extends Controller
{
    /** Save the current user's style / board background (optionally as the team default). */
    public function update(Request $request)
    {
        $data = $request->validate([
            'style' => 'required|in:'.implode(',', array_keys(UiStyle::STYLES)),
            'board' => 'required|in:'.implode(',', array_keys(UiStyle::BOARDS)),
            'team_default' => 'nullable|boolean',
        ]);
        $user = $request->user();
        DB::table('users')->where('id', $user->id)->update(['ui_style' => $data['style'], 'ui_board' => $data['board']]);

        // The owner's choice is the default for the team. "Apply to my team" clears
        // employees' own picks so everyone follows it (they can still change theirs later).
        $applied = 0;
        if (! empty($data['team_default']) && UiStyle::isOwner($user)) {
            $applied = DB::table('users')->where('admin_id', $user->id)->where('id', '!=', $user->id)
                ->update(['ui_style' => null, 'ui_board' => null]);
        }
        UiStyle::remember($data['style']);
        UiStyle::forget();

        return response()->json(['ok' => true, 'style' => $data['style'], 'board' => $data['board'], 'team_updated' => $applied]);
    }

    /**
     * Lead count and total value per stage for one pipeline (Kommo-style column headers).
     * Employees only count leads assigned to them, admins see the whole company.
     */
    public function stageTotals(Request $request)
    {
        $request->validate(['pipeline_id' => 'required|integer']);
        $user = $request->user();
        // Same visibility and filters as the board itself, so the ₹ total matches the cards shown.
        $q = \App\Models\Lead::visibleTo($user)->where('leads.pipeline_id', $request->pipeline_id);
        $term = trim((string) $request->input('q', ''));
        if ($term !== '') {
            $like = '%'.$term.'%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhereHas('contact', fn ($c) => $c->where('name', 'like', $like)
                ->orWhereHas('phones', fn ($p) => $p->where('phone', 'like', $like))
                ->orWhereHas('emails', fn ($e) => $e->where('email', 'like', $like))
                ->orWhereHas('companies', fn ($co) => $co->where('name', 'like', $like))));
        }
        Search\LeadSearch::apply($q, $request);
        $rows = $q->toBase()->reorder()->groupBy('leads.stage_id')
            ->selectRaw('leads.stage_id as stage_id, COUNT(*) as leads, COALESCE(SUM(leads.value), 0) as total')->get();

        return response()->json(['stages' => $rows->keyBy('stage_id')]);
    }
}
