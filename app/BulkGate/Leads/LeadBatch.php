<?php

namespace App\BulkGate\Leads;

use App\Models\Lead;
use App\Services\Mcp\Tools\LeadTools;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Many leads at once, with what an agent needs to act on them (get_leads_batch, and later
 * the bulk lane's read_leads job). A fixed number of queries whatever the count: one for
 * the leads, one per eager-loaded relation, and one window query (ROW_NUMBER per lead)
 * per kind of child row — never one query per lead.
 *
 *   LeadBatch::read($companyId, [12, 13, 99], ['notes', 'chats', 'followups', 'contact'], 20)
 *   → ['leads' => [['lead' => …, 'contact' => …, 'notes' => […], 'last_messages' => […], 'followups' => […]]], 'missing_ids' => [99]]
 *
 * The lead block is get_lead's own summary (LeadTools::summary) plus tags, so the two
 * tools never drift apart. Data Source leads and other companies' leads are "missing",
 * exactly as get_lead refuses them.
 */
class LeadBatch
{
    public const MAX_IDS = 100;

    public const MAX_PER_LEAD = 50;

    public const DEFAULT_PER_LEAD = 20;

    public const INCLUDES = ['notes', 'chats', 'followups', 'contact'];

    /** Follow-up statuses still waiting for someone; listed first. */
    private const OPEN_FOLLOWUPS = ['pending', 'in_progress'];

    /**
     * @param  int[]  $leadIds
     * @param  string[]  $include
     */
    public static function read(int $companyId, array $leadIds, array $include = self::INCLUDES, int $perLead = self::DEFAULT_PER_LEAD): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $leadIds), fn ($id) => $id > 0)));
        $include = array_values(array_intersect(self::INCLUDES, $include));
        $perLead = max(1, min(self::MAX_PER_LEAD, $perLead));

        $leads = $ids === [] ? collect() : Lead::query()
            ->where('admin_id', $companyId)
            ->whereIn('id', $ids)
            ->with(['contact.phones', 'contact.emails', 'stage', 'pipeline', 'assignee', 'tags'])
            ->get()
            ->keyBy('id');

        $found = $leads->keys()->map(fn ($id) => (int) $id)->all();
        $notes = in_array('notes', $include, true) ? self::notes($found, $perLead) : null;
        $messages = in_array('chats', $include, true) ? self::messages($found, $perLead) : null;
        $followups = in_array('followups', $include, true) ? self::followups($found, $perLead) : null;
        $summary = app(LeadTools::class);

        $out = [];
        foreach ($ids as $id) {               // in the order asked for
            $lead = $leads->get($id);
            if (! $lead) {
                continue;
            }
            $row = ['lead' => $summary->summary($lead) + ['tags' => $lead->tags->pluck('name')->values()->all()]];
            if (in_array('contact', $include, true)) {
                $row['contact'] = self::contact($lead);
            }
            if ($notes !== null) {
                $row['notes'] = $notes->get($id, []);
            }
            if ($messages !== null) {
                $row['last_messages'] = $messages->get($id, []);
            }
            if ($followups !== null) {
                $row['followups'] = $followups->get($id, []);
            }
            $out[] = $row;
        }

        return ['leads' => $out, 'missing_ids' => array_values(array_diff($ids, $found))];
    }

    /** The full contact card (identity numbers are never included). */
    private static function contact(Lead $lead): ?array
    {
        $c = $lead->contact;

        return $c ? [
            'id' => $c->id,
            'name' => $c->name,
            'phones' => $c->phones->pluck('phone')->filter()->values()->all(),
            'emails' => $c->emails->pluck('email')->filter()->values()->all(),
            'address' => $c->address,
            'city' => $c->city,
            'taluka' => $c->taluka,
            'district' => $c->district,
            'state' => $c->state,
            'country' => $c->country,
            'zip_code' => $c->zip_code,
            'source_id' => $c->source_id,
            'created_at' => optional($c->created_at)->toIso8601String(),
        ] : null;
    }

    /** @return Collection<int, array> lead id => newest notes */
    private static function notes(array $leadIds, int $perLead): Collection
    {
        if ($leadIds === []) {
            return collect();
        }
        $ranked = DB::table('notes')
            ->select('notes.id', 'notes.lead_id', 'notes.note', 'notes.created_by', 'notes.created_at', 'notes.updated_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY notes.lead_id ORDER BY notes.id DESC) AS rn')
            ->whereIn('notes.lead_id', $leadIds);

        return self::top($ranked, $perLead)
            ->leftJoin('users', 'users.id', '=', 'r.created_by')
            ->orderBy('r.lead_id')->orderBy('r.rn')
            ->get(['r.*', 'users.name as author_name'])
            ->groupBy('lead_id')
            ->map(fn ($rows) => $rows->map(fn ($n) => [
                'id' => (int) $n->id,
                'note' => $n->note,
                'created_by' => $n->created_by ? ['id' => (int) $n->created_by, 'name' => $n->author_name] : null,
                'created_at' => self::iso($n->created_at),
                'updated_at' => self::iso($n->updated_at),
            ])->values()->all());
    }

    /** @return Collection<int, array> lead id => newest WhatsApp messages (WhatsApp Lite chats + WhatsApp Cloud API) */
    private static function messages(array $leadIds, int $perLead): Collection
    {
        if ($leadIds === []) {
            return collect();
        }
        $lite = DB::table('walite_messages as m')
            ->join('walite_chats as c', 'c.id', '=', 'm.chat_id')
            ->select('m.id', 'c.lead_id', 'm.chat_id', 'm.from_me', 'm.type', 'm.body', 'm.media_path', 'm.media_name', 'm.status', 'm.revoked_at', 'm.edited_at', 'm.sent_at', 'm.created_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY c.lead_id ORDER BY COALESCE(m.sent_at, m.created_at) DESC, m.id DESC) AS rn')
            ->whereIn('c.lead_id', $leadIds);
        $cloud = DB::table('whatsapp_messages')
            ->select('id', 'lead_id', 'direction', 'body', 'template_name', 'status', 'source', 'sent_at', 'created_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY lead_id ORDER BY COALESCE(sent_at, created_at) DESC, id DESC) AS rn')
            ->whereIn('lead_id', $leadIds);

        $rows = self::top($lite, $perLead)->get()->map(fn ($m) => [
            'lead_id' => (int) $m->lead_id,
            'message' => [
                'id' => (int) $m->id,
                'channel' => 'walite',
                'chat_id' => (int) $m->chat_id,
                'lead_id' => (int) $m->lead_id,
                'direction' => $m->from_me ? 'outbound' : 'inbound',
                'type' => $m->type,
                'body' => $m->revoked_at ? null : $m->body,
                'deleted' => (bool) $m->revoked_at,
                'edited' => (bool) $m->edited_at,
                'media_url' => $m->media_path ? self::route('walite.media', (int) $m->id) : null,
                'media_name' => $m->media_name,
                'status' => $m->status,
                'created_at' => self::iso($m->sent_at ?? $m->created_at),
            ],
        ])->concat(self::top($cloud, $perLead)->get()->map(fn ($m) => [
            'lead_id' => (int) $m->lead_id,
            'message' => [
                'id' => (int) $m->id,
                'channel' => 'whatsapp',
                'chat_id' => null,
                'lead_id' => (int) $m->lead_id,
                'direction' => $m->direction,
                'type' => $m->template_name ? 'template' : 'text',
                'body' => $m->body,
                'template_name' => $m->template_name,
                'source' => $m->source,
                'status' => $m->status,
                'created_at' => self::iso($m->sent_at ?? $m->created_at),
            ],
        ]));

        // Both channels together, newest first, cut to the per-lead limit.
        return $rows->groupBy('lead_id')->map(fn ($list) => $list->pluck('message')
            ->sortByDesc(fn ($m) => $m['created_at'].'|'.str_pad((string) $m['id'], 12, '0', STR_PAD_LEFT))
            ->take($perLead)->values()->all());
    }

    /** @return Collection<int, array> lead id => follow-ups, open ones first, then the latest */
    private static function followups(array $leadIds, int $perLead): Collection
    {
        if ($leadIds === []) {
            return collect();
        }
        $open = "'".implode("','", self::OPEN_FOLLOWUPS)."'";
        $ranked = DB::table('followups')
            ->select('id', 'lead_id', 'stage_id', 'type', 'title', 'description', 'priority', 'status', 'followup_date', 'completed_at', 'assigned_to', 'source', 'is_manual', 'created_at')
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY lead_id ORDER BY (status IN ({$open})) DESC, followup_date DESC, id DESC) AS rn")
            ->whereIn('lead_id', $leadIds);

        return self::top($ranked, $perLead)
            ->leftJoin('users', 'users.id', '=', 'r.assigned_to')
            ->orderBy('r.lead_id')->orderBy('r.rn')
            ->get(['r.*', 'users.name as assignee_name'])
            ->groupBy('lead_id')
            ->map(fn ($rows) => $rows->map(fn ($f) => [
                'id' => (int) $f->id,
                'lead_id' => (int) $f->lead_id,
                'type' => $f->type,
                'title' => $f->title,
                'description' => $f->description,
                'priority' => $f->priority,
                'status' => $f->status,
                'followup_date' => self::iso($f->followup_date),
                'completed_at' => self::iso($f->completed_at),
                'stage_id' => $f->stage_id ? (int) $f->stage_id : null,
                'assigned_to' => $f->assigned_to ? ['id' => (int) $f->assigned_to, 'name' => $f->assignee_name] : null,
                'source' => $f->source,
                'is_manual' => (bool) $f->is_manual,
                'created_at' => self::iso($f->created_at),
            ])->values()->all());
    }

    /** SELECT … FROM (ranked) AS r WHERE r.rn <= $n */
    private static function top(Builder $ranked, int $n): Builder
    {
        return DB::query()->fromSub($ranked, 'r')->where('r.rn', '<=', $n);
    }

    private static function iso($value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }

    private static function route(string $name, int $id): ?string
    {
        try {
            return route($name, $id);
        } catch (\Throwable) {
            return null;
        }
    }
}
