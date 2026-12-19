<?php

namespace App\WaLite\Automation\Http;

use App\Http\Controllers\Admin\PipelineController;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\WaLite\Automation\Broadcaster;
use App\WaLite\Automation\Models\Broadcast;
use App\WaLite\Automation\Models\BroadcastRecipient;
use App\WaLite\Automation\Models\Template;
use App\WaLite\Automation\Outbox;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** WhatsApp Lite → Broadcasts. Sends to leads picked with the pipeline search, slowly, from one number. */
class BroadcastController extends Controller
{
    public function index()
    {
        return view('walite.studio.broadcasts', [
            'broadcasts' => Broadcast::with('account')->where('admin_id', Access::adminId())->latest('id')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(Access::canBroadcast(), 403);
        $adminId = Access::adminId();
        $filters = json_decode((string) $request->query('filters', ''), true) ?: [];

        return view('walite.studio.broadcast-create', [
            'accounts' => Access::accounts()->orderBy('name')->get(),
            'templates' => Template::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'body', 'media_name']),
            'pipelines' => CrmBridge::pipelines($adminId),
            'stagesByPipeline' => CrmBridge::stagesByPipeline($adminId),
            'tags' => Tag::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'saved' => DB::table('setu_saved_searches')->where('user_id', auth()->id())->orderBy('name')->get(['id', 'name', 'params', 'pipeline_id']),
            'pipelineId' => $request->query('pipeline_id') === 'all' ? 'all' : ($request->integer('pipeline_id') ?: null),
            'filters' => $filters,
            'leadIds' => array_values(array_filter(array_map('intval', explode(',', (string) $request->query('lead_ids', ''))))),
            'placeholders' => Outbox::PLACEHOLDERS,
            'limits' => ['minute' => Broadcast::MAX_PER_MINUTE, 'day' => Broadcast::MAX_PER_DAY],
            'optOut' => Broadcaster::optOutTag(),
        ]);
    }

    /** How many leads (and WhatsApp numbers) an audience reaches, before saving. */
    public function audience(Request $request)
    {
        $ids = $this->leadIds($request);
        $withPhone = 0;
        $seen = [];
        foreach (array_slice($ids, 0, 1500) as $id) {
            $k = ($p = CrmBridge::primaryPhoneForLead($id)) ? CrmBridge::phoneKey($p) : null;
            if ($k && ! isset($seen[$k])) {
                $seen[$k] = true;
                $withPhone++;
            }
        }

        return response()->json(['leads' => count($ids), 'numbers' => $withPhone, 'max' => (int) config('walite.broadcast.max_recipients', 1000)]);
    }

    public function store(Request $request)
    {
        abort_unless(Access::canBroadcast(), 403);
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'account_id' => 'required|integer',
            'template_id' => 'nullable|integer',
            'body' => 'nullable|string|max:4096',
            'file' => 'nullable|file|max:'.(int) config('walite.max_upload_mb', 16) * 1024,
            'files' => 'nullable|array|max:'.Broadcast::MAX_FILES,
            'files.*' => 'file|max:'.(int) config('walite.max_upload_mb', 16) * 1024,
            'per_minute' => 'required|integer|min:1|max:'.Broadcast::MAX_PER_MINUTE,
            'daily_cap' => 'required|integer|min:1|max:'.Broadcast::MAX_PER_DAY,
            'when' => 'required|in:now,later',
            'scheduled_at' => 'nullable|required_if:when,later|date|after:now',
            'confirm' => 'accepted',
        ], ['confirm.accepted' => 'Tick the box to confirm these people agreed to hear from you on WhatsApp.']);
        $account = Access::accounts()->findOrFail($d['account_id']);
        $tpl = ! empty($d['template_id']) ? Template::where('admin_id', Access::adminId())->find($d['template_id']) : null;
        $uploads = array_values(array_filter(array_merge([$request->file('file')], (array) $request->file('files', []))));
        if (count($uploads) > Broadcast::MAX_FILES) {
            return response()->json(['message' => 'Attach at most '.Broadcast::MAX_FILES.' files.'], 422);
        }
        if (trim((string) ($d['body'] ?? '')) === '' && ! $tpl && ! $uploads) {
            return response()->json(['message' => 'Write a message, pick a template or attach a file.'], 422);
        }
        $ids = $this->leadIds($request);
        if (! $ids) {
            return response()->json(['message' => 'No leads match this audience.'], 422);
        }

        $b = new Broadcast([
            'admin_id' => Access::adminId(), 'account_id' => $account->id, 'name' => $d['name'],
            'template_id' => $tpl->id ?? null, 'body' => $d['body'] ?? null,
            'pipeline_id' => $request->integer('pipeline_id') ?: null, 'filters' => $this->audienceParams($request),
            'per_minute' => $d['per_minute'], 'daily_cap' => $d['daily_cap'], 'created_by' => auth()->id(),
            'status' => $d['when'] === 'later' ? 'scheduled' : 'sending',
            'scheduled_at' => $d['when'] === 'later' ? $d['scheduled_at'] : now(),
            'started_at' => $d['when'] === 'later' ? null : now(),
        ]);
        $extra = [];
        foreach ($uploads as $i => $file) {                    // the first file goes with the message, the rest follow it
            $name = $file->getClientOriginalName() ?: 'file';
            $path = 'walite/broadcasts/'.Access::adminId().'/'.Str::random(8).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            Storage::disk(config('walite.media_disk', 'local'))->put($path, file_get_contents($file->getRealPath()));
            $m = ['path' => $path, 'mime' => $file->getMimeType() ?: 'application/octet-stream', 'name' => mb_substr($name, 0, 250)];
            if ($i === 0) {
                $b->media_path = $m['path'];
                $b->media_mime = $m['mime'];
                $b->media_name = $m['name'];
            } else {
                $extra[] = $m;
            }
        }
        $b->extra_media = $extra ?: null;
        $b->save();
        $stats = Broadcaster::fill($b, $ids);
        if (! $stats['added']) {
            $b->update(['status' => 'cancelled', 'last_error' => 'None of the leads has a WhatsApp number that can be messaged.']);
        }

        return response()->json(['redirect' => route('walite.broadcasts.show', $b), 'stats' => $stats]);
    }

    public function show(Broadcast $broadcast)
    {
        $this->own($broadcast);
        $recipients = BroadcastRecipient::where('broadcast_id', $broadcast->id)->orderBy('id')->paginate(100);
        $leadTitles = DB::table('leads')->whereIn('id', $recipients->pluck('lead_id')->filter())->pluck('title', 'id');

        return view('walite.studio.broadcast-show', ['b' => $broadcast->load('account'), 'recipients' => $recipients, 'leadTitles' => $leadTitles,
            'template' => $broadcast->template_id ? Template::find($broadcast->template_id) : null]);
    }

    public function status(Broadcast $broadcast)
    {
        $this->own($broadcast);

        return response()->json($broadcast->only(['status', 'total', 'sent', 'failed', 'replied', 'last_error']) + ['progress' => $broadcast->progress()]);
    }

    public function action(Request $request, Broadcast $broadcast)
    {
        abort_unless(Access::canBroadcast(), 403);
        $this->own($broadcast);
        $a = $request->validate(['action' => 'required|in:pause,resume,cancel'])['action'];
        $map = ['pause' => [['sending', 'scheduled'], 'paused'], 'resume' => [['paused'], 'sending'], 'cancel' => [['sending', 'scheduled', 'paused', 'draft'], 'cancelled']];
        [$from, $to] = $map[$a];
        if (in_array($broadcast->status, $from, true)) {
            $broadcast->update(['status' => $to, 'last_error' => null, 'finished_at' => $to === 'cancelled' ? now() : $broadcast->finished_at,
                'started_at' => $broadcast->started_at ?: ($to === 'sending' ? now() : null)]);
        }

        return response()->json(['status' => $broadcast->status]);
    }

    /* ------------------------------------------------------------------ */

    /**
     * Audience = explicit lead ids, or one pipeline / every pipeline + search parameters (the pipeline page's
     * search, so the same leads come out). The broadcast form adds its own filters on top:
     *   x_stages        stage ids of the chosen pipeline (their employee sub-pipeline stages are included)
     *   x_stage_names   stage names, for "All pipelines" (each pipeline's stages with those names)
     *   x_tags + x_tag_mode (any / all), x_exclude_tags, x_no_tags, x_status   (App\SetuUi\Search\LeadSearch)
     *   limit + order   at most this many leads: newest (default), oldest or random first
     */
    private function leadIds(Request $request): array
    {
        $explicit = array_values(array_filter(array_map('intval', (array) $request->input('lead_ids', []))));
        if ($explicit) {
            $q = Lead::visibleTo(auth()->user())->whereIn('id', $explicit);

            return $q->pluck('id')->map(fn ($i) => (int) $i)->all();
        }
        $params = $this->audienceParams($request);
        $pipelines = $this->audiencePipelines($request, $params);
        if (! $pipelines) {
            return [];
        }

        $stageIds = self::ints($params['x_stages'] ?? []);
        $stageNames = array_map(fn ($n) => mb_strtolower(trim($n)), self::strings($params['x_stage_names'] ?? []));
        unset($params['x_stages'], $params['x_stage_names'], $params['limit'], $params['order'], $params['all_pipelines']);
        $byStage = $stageIds || $stageNames;

        $ids = [];
        foreach ($pipelines as $pipeline) {
            $p = $params;
            if ($byStage) {
                $want = PiplelineStages::where('pipeline_id', $pipeline->id)
                    ->where(function ($q) use ($stageIds, $stageNames) {
                        $q->whereIn('id', $stageIds ?: [0]);
                        if ($stageNames) {
                            $q->orWhereIn(DB::raw('LOWER(TRIM(name))'), $stageNames);
                        }
                    })->pluck('id')->all();
                if (! $want) {
                    continue;                                 // this pipeline has none of the chosen stages
                }
                $children = PiplelineStages::whereIn('master_stage_id', $want)->pluck('id')->all();
                $p['x_stages'] = implode(',', array_unique(array_merge($want, $children)));
            }
            $sub = Request::create('/', 'GET', $p);
            $sub->setUserResolver(fn () => auth()->user());
            $res = app(PipelineController::class)->leadIds($sub, $pipeline);
            $data = method_exists($res, 'getData') ? $res->getData(true) : [];
            foreach ((array) ($data['ids'] ?? []) as $id) {
                $ids[(int) $id] = true;                       // a master board also shows its sub-pipelines' leads
            }
        }
        $ids = array_keys($ids);

        return $this->limitAndOrder($ids, $this->audienceParams($request));
    }

    /** "All pipelines", or the one chosen pipeline of this account. */
    private function audiencePipelines(Request $request, array $params): array
    {
        $base = Pipeline::where('admin_id', Access::adminId())->whereNull('datasource_pipeline_id');
        if (! empty($params['all_pipelines'])) {
            return $base->orderBy('id')->get()->all();
        }
        $pipelineId = $request->integer('pipeline_id');
        $pipeline = $pipelineId ? $base->find($pipelineId) : null;

        return $pipeline ? [$pipeline] : [];
    }

    private function limitAndOrder(array $ids, array $params): array
    {
        if (! $ids) {
            return [];
        }
        $order = (string) ($params['order'] ?? 'newest');
        $limit = max(0, (int) ($params['limit'] ?? 0));
        if ($order === 'random') {
            shuffle($ids);
        } else {
            $sorted = [];
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (DB::table('leads')->whereIn('id', $chunk)->get(['id', 'created_at']) as $r) {
                    $sorted[(int) $r->id] = (string) $r->created_at;
                }
            }
            $order === 'oldest' ? asort($sorted) : arsort($sorted);
            $ids = array_keys($sorted);
        }

        return $limit ? array_slice($ids, 0, $limit) : $ids;
    }

    private function audienceParams(Request $request): array
    {
        $p = (array) $request->input('filters', []);
        if (is_string($request->input('filters'))) {
            $p = json_decode($request->input('filters'), true) ?: [];
        }
        if ($request->input('pipeline_id') === 'all') {
            $p['all_pipelines'] = 1;
        }

        return array_filter($p, fn ($v, $k) => $k === 'q' || str_starts_with((string) $k, 'x_') || in_array($k, ['source', 'contacttype', 'transport', 'country', 'state', 'city', 'taluka', 'district', 'zip', 'destination', 'branding', 'stage', 'limit', 'order', 'all_pipelines'], true), ARRAY_FILTER_USE_BOTH);
    }

    private static function strings($v): array
    {
        $v = is_array($v) ? $v : (($v === null || $v === '') ? [] : [$v]);

        return array_values(array_filter(array_map(fn ($x) => trim((string) $x), $v), fn ($x) => $x !== ''));
    }

    private static function ints($v): array
    {
        $v = is_array($v) ? $v : explode(',', (string) $v);

        return array_values(array_unique(array_filter(array_map('intval', $v))));
    }

    private function own(Broadcast $b): void
    {
        abort_unless((int) $b->admin_id === Access::adminId(), 404);
    }
}
