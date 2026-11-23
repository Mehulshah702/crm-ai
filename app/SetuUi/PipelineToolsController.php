<?php

namespace App\SetuUi;

use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\Tag;
use App\SetuUi\Board\CardLayout;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Lead tags (instant save), saved searches and board card layouts. */
class PipelineToolsController extends Controller
{
    private const TAG_COLOURS = ['#3D8AF7', '#2FB67C', '#F2994A', '#EB5757', '#9B51E0', '#00A3BF', '#D4A017', '#E8559A', '#5B6B7C'];

    /* ---------------------------------------------------------------- tags */

    /** Replace a lead's tags with the given names; unknown names become new company tags. */
    public function syncTags(Request $request, int $lead)
    {
        $user = auth()->user();
        $adminId = (int) ($user->admin_id ?? $user->id);
        $lead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo($user)->findOrFail($lead);
        abort_unless($user->can('pipeline.view'), 403);

        $names = collect((array) $request->input('tags', []))
            ->map(fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n)))
            ->filter(fn ($n) => $n !== '' && mb_strlen($n) <= 50)
            ->unique(fn ($n) => mb_strtolower($n))->values();

        $existing = Tag::where('admin_id', $adminId)->get();
        $ids = [];
        $created = [];
        foreach ($names as $name) {
            $tag = $existing->first(fn ($t) => mb_strtolower($t->name) === mb_strtolower($name));
            if (! $tag) {
                $tag = Tag::create([
                    'name' => $name, 'admin_id' => $adminId, 'created_by' => $user->id,
                    'color' => self::TAG_COLOURS[(int) $existing->count() % count(self::TAG_COLOURS)],
                ]);
                $existing->push($tag);
                $created[] = $tag->name;
            }
            $ids[] = $tag->id;
        }

        $before = $lead->tags()->pluck('name')->sort()->values()->all();
        $lead->tags()->sync($ids);
        $after = $lead->tags()->pluck('name')->sort()->values()->all();

        if ($before !== $after) {
            $added = array_values(array_diff($after, $before));
            $removed = array_values(array_diff($before, $after));
            DB::table('lead_histories')->insert([
                'lead_id' => $lead->id, 'user_id' => $user->id, 'action' => 'tags_changed',
                'description' => trim(($added ? 'Tags added: '.implode(', ', $added).'. ' : '').($removed ? 'Tags removed: '.implode(', ', $removed).'.' : '')),
                'meta' => json_encode(['added' => $added, 'removed' => $removed]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return response()->json([
            'tags' => $lead->tags()->get(['tags.id', 'tags.name', 'tags.color']),
            'created' => $created,
        ]);
    }

    /** Days the lead has been in its current stage (Kommo shows "Initial contact (12 days)"). */
    public function stageAge(int $lead)
    {
        $l = Lead::visibleTo(auth()->user())->findOrFail($lead);
        $since = DB::table('lead_histories')->where('lead_id', $l->id)->whereIn('action', ['stage_changed', 'Lead Created', 'created'])
            ->orderByDesc('created_at')->value('created_at') ?: $l->created_at;

        return response()->json(['days' => (int) \Illuminate\Support\Carbon::parse($since)->startOfDay()->diffInDays(now()->startOfDay())]);
    }

    /* ------------------------------------------------------ saved searches */

    public function searches(Request $request)
    {
        return response()->json(['searches' => $this->searchQuery($request)->orderBy('name')->get(['id', 'name', 'params', 'pipeline_id'])
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'params' => json_decode($s->params, true) ?: [], 'pipeline_id' => $s->pipeline_id])]);
    }

    public function saveSearch(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:60', 'params' => 'required|array', 'pipeline_id' => 'nullable|integer']);
        $user = auth()->user();
        $params = array_filter($d['params'], fn ($v, $k) => str_starts_with((string) $k, 'x_') || in_array($k, ['q'], true), ARRAY_FILTER_USE_BOTH);
        $id = DB::table('setu_saved_searches')->insertGetId([
            'user_id' => $user->id, 'admin_id' => (int) ($user->admin_id ?? $user->id),
            'pipeline_id' => $d['pipeline_id'] ?? null, 'name' => $d['name'], 'params' => json_encode($params),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['id' => $id]);
    }

    public function deleteSearch(Request $request, int $id)
    {
        $this->searchQuery($request)->where('id', $id)->delete();

        return response()->json(['ok' => true]);
    }

    private function searchQuery(Request $request)
    {
        // Saved searches are personal: each user sees only their own.
        return DB::table('setu_saved_searches')->where('user_id', auth()->id());
    }

    /* -------------------------------------------------------- card layouts */

    public function cardLayout(Pipeline $pipeline)
    {
        $this->authorizePipeline($pipeline);
        $rows = CardLayout::rows($pipeline->id);

        return response()->json([
            'fields' => CardLayout::FIELDS,
            'default' => $rows[0] ?? CardLayout::DEFAULT,
            'overrides' => (object) array_diff_key($rows, [0 => true]),
            'stages' => $pipeline->stages()->orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function saveCardLayout(Request $request, Pipeline $pipeline)
    {
        $this->authorizePipeline($pipeline);
        abort_unless(auth()->user()->can('pipeline.manage') || auth()->user()->can('pipeline.edit'), 403);
        $d = $request->validate([
            'default' => 'present|array', 'default.*' => 'string',
            'overrides' => 'nullable|array',
        ]);
        $stageIds = $pipeline->stages()->pluck('id')->map(fn ($i) => (int) $i)->all();

        DB::transaction(function () use ($pipeline, $d, $stageIds) {
            DB::table('setu_card_layouts')->where('pipeline_id', $pipeline->id)->delete();
            $rows = [[0, CardLayout::clean($d['default'])]];
            foreach ((array) ($d['overrides'] ?? []) as $stageId => $fields) {
                if (in_array((int) $stageId, $stageIds, true) && is_array($fields)) {
                    $rows[] = [(int) $stageId, CardLayout::clean($fields)];
                }
            }
            foreach ($rows as [$stageId, $fields]) {
                DB::table('setu_card_layouts')->insert([
                    'pipeline_id' => $pipeline->id, 'stage_id' => $stageId ?: null, 'fields' => json_encode($fields),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        CardLayout::forget($pipeline->id);

        return response()->json(['ok' => true]);
    }

    /* -------------------------------------------------------- stage colours */

    /** Colour codes of a pipeline's stages: { stage_id: "#RRGGBB" }. */
    public function stageColors(Pipeline $pipeline)
    {
        $this->authorizePipeline($pipeline);

        return response()->json(['colors' => (object) DB::table('setu_stage_colors')->where('pipeline_id', $pipeline->id)->pluck('color', 'stage_id')]);
    }

    /** Set (or clear, with an empty colour) one stage's colour. */
    public function saveStageColor(Request $request, int $stage)
    {
        $row = DB::table('pipleline_stages')->where('id', $stage)->first(['id', 'pipeline_id']);
        abort_unless($row, 404);
        $pipeline = Pipeline::findOrFail($row->pipeline_id);
        $this->authorizePipeline($pipeline);
        abort_unless(auth()->user()->can('pipeline.manage') || auth()->user()->can('pipeline.edit'), 403);
        $d = $request->validate(['color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);

        if (empty($d['color'])) {
            DB::table('setu_stage_colors')->where('stage_id', $stage)->delete();
        } else {
            DB::table('setu_stage_colors')->updateOrInsert(['stage_id' => $stage],
                ['pipeline_id' => $pipeline->id, 'color' => strtoupper($d['color']), 'updated_at' => now(), 'created_at' => now()]);
        }

        return response()->json(['ok' => true, 'color' => $d['color'] ? strtoupper($d['color']) : null]);
    }

    private function authorizePipeline(Pipeline $pipeline): void
    {
        $user = auth()->user();
        abort_unless((int) $pipeline->admin_id === (int) ($user->admin_id ?? $user->id) && $user->can('pipeline.view'), 403);
    }
}
