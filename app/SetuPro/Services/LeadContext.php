<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plain-text picture of a lead for the AI: facts, open tasks, and one merged, dated timeline. */
class LeadContext
{
    public static function facts(int $leadId): ?array
    {
        $l = DB::table('leads')->where('leads.id', $leadId)->whereNull('leads.deleted_at')
            ->leftJoin('contacts', 'contacts.id', '=', 'leads.contact_id')
            ->leftJoin('pipelines', 'pipelines.id', '=', 'leads.pipeline_id')
            ->leftJoin('pipleline_stages as st', 'st.id', '=', 'leads.stage_id')
            ->leftJoin('sources', 'sources.id', '=', 'leads.source_id')
            ->first(['leads.*', 'contacts.name as contact', 'contacts.city', 'contacts.state', 'pipelines.name as pipeline', 'st.name as stage', 'sources.name as source']);
        if (! $l) {
            return null;
        }
        $phones = DB::table('contact_company_phones')->where('contact_id', $l->contact_id)->pluck('phone')->all();
        $company = DB::table('contact_companies')->where('contact_id', $l->contact_id)->value('name');
        $tags = DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')->where('taggable_type', \App\Models\Lead::class)->where('taggable_id', $leadId)->pluck('tags.name')->all();
        $stages = DB::table('pipleline_stages')->where('pipeline_id', $l->pipeline_id)->orderBy('position')->get(['id', 'name']);

        return [
            'id' => $l->id, 'title' => $l->title, 'contact' => $l->contact, 'company' => $company, 'phones' => $phones,
            'city' => trim(($l->city ?? '').' '.($l->state ?? '')), 'owner' => Pro::userName($l->assigned_to), 'owner_id' => $l->assigned_to,
            'pipeline' => $l->pipeline, 'pipeline_id' => $l->pipeline_id, 'stage' => $l->stage, 'stage_id' => $l->stage_id,
            'stages' => $stages->map(fn ($s) => $s->id.'='.$s->name)->implode(', '),
            'status' => $l->status, 'value' => $l->value, 'priority' => $l->priority, 'source' => $l->source, 'tags' => $tags,
            'created' => Carbon::parse($l->created_at)->format('d M Y'),
            'last_activity' => $l->last_activity_at ? Carbon::parse($l->last_activity_at)->format('d M Y H:i') : null,
            'days_quiet' => $l->last_activity_at ? (int) Carbon::parse($l->last_activity_at)->diffInDays(now()) : null,
        ];
    }

    /** Merged timeline, oldest first, newest $limit entries. */
    public static function timeline(int $leadId, int $limit = 70): array
    {
        $rows = [];
        foreach (DB::table('lead_histories')->where('lead_id', $leadId)->orderByDesc('id')->limit($limit)->get() as $h) {
            if (str_starts_with((string) $h->action, 'WhatsApp Lite ')) {
                continue;   // WhatsApp messages come from the chat itself below
            }
            if (in_array($h->action, ['SMS Sent', 'SMS Received'], true) && \App\SetuSms\SmsFacts::available($leadId)) {
                continue;   // Setu-SMS messages come from the conversation itself below, in full (when it could not be fetched, the one-line rows stay)
            }
            $rows[] = [$h->created_at, Pro::userName($h->user_id).' — '.$h->action.': '.$h->description];
        }
        foreach (DB::table('notes')->where('lead_id', $leadId)->orderByDesc('id')->limit(20)->get(['created_at', 'created_by', 'note']) as $n) {
            $rows[] = [$n->created_at, 'Note by '.Pro::userName($n->created_by).': '.strip_tags((string) $n->note)];
        }
        if (Schema::hasTable('walite_chats')) {
            $chatIds = DB::table('walite_chats')->where('lead_id', $leadId)->pluck('id');
            foreach (DB::table('walite_messages')->whereIn('chat_id', $chatIds)->orderByDesc('sent_at')->limit(60)->get() as $m) {
                $who = $m->from_me ? 'WhatsApp from us'.($m->sent_by_user_id ? ' ('.Pro::userName($m->sent_by_user_id).')' : '') : 'WhatsApp from customer';
                $rows[] = [$m->sent_at, $who.': '.(trim((string) $m->body) !== '' ? $m->body : '['.$m->type.($m->media_name ? ' '.$m->media_name : '').']')];
            }
        }
        foreach (\App\SetuSms\SmsFacts::lines($leadId, 40) as $line) {
            $rows[] = $line;   // the SMS conversation (Setu-SMS): customer texts, and ours with who wrote them (a person, the AI auto-reply, a rule)
        }
        if (Schema::hasTable('social_threads')) {
            $tids = DB::table('social_threads')->where('lead_id', $leadId)->pluck('id');
            foreach (DB::table('social_messages')->whereIn('thread_id', $tids)->orderByDesc('sent_at')->limit(30)->get() as $m) {
                $rows[] = [$m->sent_at, ($m->from_me ? 'Social message from us' : 'Social message from customer').': '.$m->body];
            }
        }
        foreach (DB::table('setu_calls')->where('lead_id', $leadId)->orderByDesc('id')->limit(15)->get() as $c) {
            $rows[] = [$c->started_at ?: $c->created_at, ($c->direction === 'in' ? 'Incoming' : 'Outgoing').' call with '.Pro::userName($c->user_id).', '.$c->status
                .', '.gmdate('i:s', (int) $c->duration_sec).($c->summary ? '. Summary: '.$c->summary : '')];
        }
        foreach (DB::table('lead_reminders')->where('lead_id', $leadId)->where('status', 'pending')->get() as $r) {
            $rows[] = [$r->created_at, 'Open task due '.Carbon::parse($r->remind_at)->format('d M H:i').': '.$r->details];
        }
        foreach (DB::table('followups')->where('lead_id', $leadId)->whereIn('status', ['pending', 'in_progress', 'rescheduled'])->get() as $f) {
            $rows[] = [$f->created_at, 'Open follow-up ('.$f->type.') due '.Carbon::parse($f->followup_date)->format('d M H:i').': '.($f->title ?: $f->description)];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a[0], (string) $b[0]));
        $rows = array_slice($rows, -$limit);

        return array_map(fn ($r) => ($r[0] ? Carbon::parse($r[0])->format('d M Y H:i') : '').' | '.mb_substr(preg_replace('/\s+/', ' ', (string) $r[1]), 0, 600), $rows);
    }

    public static function text(int $leadId, int $limit = 70): string
    {
        $f = self::facts($leadId);
        if (! $f) {
            return '';
        }
        $lines = [
            "LEAD #{$f['id']}: {$f['title']}",
            // The AI switch is off: AI reads and summarises this lead, nothing more.
            ...(\App\Services\LeadAi::enabled($leadId) ? [] : ['AI SWITCH: OFF. A person made this lead read-only for AI: only summarise and answer questions about it; suggest no actions and write no message or reply for this customer.']),
            'Contact: '.($f['contact'] ?: '-').($f['company'] ? ', company '.$f['company'] : '').($f['city'] ? ', '.$f['city'] : ''),
            'Phones: '.(implode(', ', $f['phones']) ?: '-'),
            "Owner: {$f['owner']} | Pipeline: {$f['pipeline']} | Stage: {$f['stage']} (stage_id {$f['stage_id']}) | Status: {$f['status']} | Priority: {$f['priority']}",
            'Value: '.($f['value'] ?: '-').' | Source: '.($f['source'] ?: '-').' | Tags: '.(implode(', ', $f['tags']) ?: '-'),
            "Created {$f['created']} | Last activity ".($f['last_activity'] ?: '-').($f['days_quiet'] !== null ? " ({$f['days_quiet']} days ago)" : ''),
            'Stages of this pipeline (id=name): '.$f['stages'],
            'TIMELINE (oldest first):',
        ];

        return implode("\n", array_merge($lines, self::timeline($leadId, $limit)));
    }
}
