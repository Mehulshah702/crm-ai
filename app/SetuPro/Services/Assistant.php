<?php

namespace App\SetuPro\Services;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The AI assistant. Each question is answered from a fresh snapshot of the CRM that the asking
 * person is allowed to see: the open lead's full timeline, or their workload (quiet leads, tasks,
 * numbers) and, for managers, the team. The model answers in JSON: a reply plus suggested actions
 * that the person confirms with a click — the assistant never changes data or messages a customer by itself.
 */
class Assistant
{
    public const ACTIONS = ['create_task', 'move_stage', 'add_note', 'whatsapp_draft', 'open_lead'];

    public static function ask(User $user, string $question, ?int $leadId = null): array
    {
        $adminId = Pro::adminId($user);
        if ($leadId && ! Pro::canSee($leadId, $user)) {
            $leadId = null;
        }
        // AI switched off for the open lead: it still answers and summarises (read-only), see cleanActions.
        $readOnly = $leadId && ! \App\Services\LeadAi::enabled($leadId);
        $context = self::context($user, $question, $leadId);
        $history = DB::table('setu_ai_messages')->where('user_id', $user->id)->where('lead_id', $leadId)
            ->where('created_at', '>=', now()->subHours(6))->orderByDesc('id')->limit(8)->get()->reverse();

        $messages = [['role' => 'system', 'content' => self::system($user)], ['role' => 'system', 'content' => "CRM SNAPSHOT\n".$context]];
        if ($readOnly) {
            $messages[] = ['role' => 'system', 'content' => 'AI is switched OFF for the open lead (a person made it read-only for AI). Answer questions and summarise only. '
                .'Return an empty actions list and do not write a WhatsApp message or reply for this customer.'];
        }
        foreach ($history as $h) {
            $messages[] = ['role' => $h->role, 'content' => mb_substr($h->content, 0, 2000)];
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        $out = Ai::json($messages);
        $reply = trim((string) ($out['reply'] ?? ''));
        $actions = $readOnly ? [] : self::cleanActions((array) ($out['actions'] ?? []), $user);

        $now = now();
        DB::table('setu_ai_messages')->insert([
            ['admin_id' => $adminId, 'user_id' => $user->id, 'lead_id' => $leadId, 'role' => 'user', 'content' => $question, 'actions' => null, 'created_at' => $now, 'updated_at' => $now],
            ['admin_id' => $adminId, 'user_id' => $user->id, 'lead_id' => $leadId, 'role' => 'assistant', 'content' => $reply, 'actions' => json_encode($actions), 'created_at' => $now, 'updated_at' => $now],
        ]);

        return ['reply' => $reply !== '' ? $reply : 'I could not form an answer. Try asking in another way.', 'actions' => $actions, 'read_only' => (bool) $readOnly];
    }

    public static function system(User $user): string
    {
        $role = Perm::allows('insights.view_team', $user) ? 'a manager/admin who sees the whole team' : 'a salesperson who sees only their own leads';
        $today = now()->timezone(config('setupro.timezone'))->format('l, d M Y');

        return <<<TXT
You are Setu AI, the sales assistant inside SetuCRM, used by an Indian business (agri-inputs, B2B and B2C sales over WhatsApp and phone).
You are talking with {$user->name}, {$role}. Today is {$today}.
Use ONLY the CRM snapshot you are given. If something is not in it, say so plainly and suggest how to find it. Never invent leads, numbers or messages.
Answer in the language the person writes in (English, Hindi, Gujarati or a mix). Be brief and practical: short paragraphs or bullet points, lead names in bold.
When you mention a lead, include its id like "#123".
Suggest concrete next steps (who to call, what to say, which stage) based on the timeline: last customer message, open tasks, days without contact, stage.
For WhatsApp replies: write as the salesperson, warm and short, no emojis overload, in the customer's language; never promise prices or stock that are not in the timeline.

Reply with ONE JSON object only:
{"reply": "<your answer, markdown allowed>",
 "actions": [ up to 4 suggested actions the user can confirm, each one of:
   {"type":"create_task","lead_id":123,"title":"Call to confirm sample delivery","due":"YYYY-MM-DD HH:MM"},
   {"type":"move_stage","lead_id":123,"stage_id":45,"reason":"..."},
   {"type":"add_note","lead_id":123,"text":"..."},
   {"type":"whatsapp_draft","lead_id":123,"text":"<message to send to the customer>"},
   {"type":"open_lead","lead_id":123}
 ]}
Only use lead ids and stage ids that appear in the snapshot. Use an empty actions list when nothing fits. You cannot do anything yourself: actions only happen when the person presses them.
TXT;
    }

    private static function context(User $user, string $question, ?int $leadId): string
    {
        $adminId = Pro::adminId($user);
        $mine = Perm::allows('insights.view_team', $user) ? null : (int) $user->id;
        $parts = ['Now: '.now()->timezone(config('setupro.timezone'))->format('l d M Y, H:i').' (India time)'];

        if ($leadId) {
            $parts[] = "The person has this lead open:\n".LeadContext::text($leadId, 80);
        }

        // Leads named in the question (phone digits or words), within what this person may see.
        foreach (self::mentioned($user, $question, $leadId) as $id) {
            $parts[] = "Lead mentioned in the question:\n".LeadContext::text($id, 35);
        }

        if (! $leadId) {
            $s = Insights::forUser($adminId, (int) $user->id);
            $parts[] = 'MY NUMBERS: '.json_encode($s);
            $stale = Insights::staleLeads($adminId, $mine ?? (int) $user->id, 15);
            if (! $stale && $mine === null) {
                $stale = Insights::staleLeads($adminId, null, 15);
            }
            $parts[] = 'QUIET LEADS (no activity for '.Pro::staleDays($adminId).'+ days; id | lead | owner | stage | days quiet | last event):'."\n"
                .collect($stale)->map(fn ($l) => "#{$l['id']} | {$l['title']} | {$l['owner']} | {$l['stage']} | {$l['days']}d | {$l['last']}")->implode("\n");
            $parts[] = "TASKS DUE (today and overdue):\n".self::tasks($adminId, $mine);
            $parts[] = 'FUNNEL (pipeline, stage, open leads, value): '.json_encode(Insights::funnel($adminId, $mine));
            if ($mine === null) {
                $parts[] = 'TEAM (per person): '.json_encode(Insights::team($adminId));
            }
            $recent = Lead::visibleTo($user)->whereNull('deleted_at')->orderByDesc('last_activity_at')->limit(12)->get(['id', 'title', 'assigned_to', 'stage_id', 'last_activity_at']);
            $stages = DB::table('pipleline_stages')->whereIn('id', $recent->pluck('stage_id'))->pluck('name', 'id');
            $parts[] = "RECENTLY ACTIVE LEADS:\n".$recent->map(fn ($l) => "#{$l->id} | {$l->title} | ".Pro::userName($l->assigned_to).' | '.($stages[$l->stage_id] ?? '').' | '.$l->last_activity_at)->implode("\n");
        }

        return mb_substr(implode("\n\n", $parts), 0, 60000);
    }

    private static function tasks(int $adminId, ?int $userId): string
    {
        $end = now()->endOfDay();
        $leadQ = DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')->when($userId, fn ($q) => $q->where('assigned_to', $userId))->select('id');
        $r = DB::table('lead_reminders')->join('leads', 'leads.id', '=', 'lead_reminders.lead_id')->whereIn('lead_reminders.lead_id', $leadQ)
            ->where('lead_reminders.status', 'pending')->where('remind_at', '<=', $end)->orderBy('remind_at')->limit(20)
            ->get(['leads.id', 'leads.title', 'remind_at as due', 'details as what']);
        $f = DB::table('followups')->join('leads', 'leads.id', '=', 'followups.lead_id')->whereIn('followups.lead_id', $leadQ)
            ->whereIn('followups.status', ['pending', 'in_progress', 'rescheduled'])->where('followup_date', '<=', $end)->orderBy('followup_date')->limit(20)
            ->get(['leads.id', 'leads.title', 'followup_date as due', DB::raw("CONCAT(followups.type, ': ', COALESCE(followups.title, followups.description, '')) as what")]);

        return $r->concat($f)->sortBy('due')->map(fn ($t) => "#{$t->id} | {$t->title} | due {$t->due} | {$t->what}")->implode("\n") ?: 'none';
    }

    private static function mentioned(User $user, string $q, ?int $exclude): array
    {
        $ids = [];
        if (preg_match_all('/#(\d{1,7})\b/', $q, $m)) {
            $ids = array_map('intval', $m[1]);
        }
        $adminId = Pro::adminId($user);
        if (preg_match_all('/\d[\d\s\-]{8,}\d/', $q, $m)) {
            foreach ($m[0] as $num) {
                foreach (Duplicates::find($adminId, $num, $user, 3) as $r) {
                    $ids[] = $r['id'];
                }
            }
        }
        $stop = ['what', 'which', 'when', 'where', 'lead', 'leads', 'call', 'today', 'with', 'from', 'this', 'that', 'have', 'about', 'please', 'tell',
            'should', 'reply', 'message', 'customer', 'kya', 'kaise', 'karna', 'aaj', 'mere', 'mujhe', 'show', 'give', 'team', 'sales', 'pipeline', 'stage', 'whatsapp'];
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q)))->filter(fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, $stop, true) && ! ctype_digit($w))->unique()->take(4);
        foreach ($words as $w) {
            $hit = Lead::visibleTo($user)->whereNull('deleted_at')->where(fn ($x) => $x->where('title', 'like', "%$w%")
                ->orWhereIn('contact_id', DB::table('contacts')->where('admin_id', $adminId)->where('name', 'like', "%$w%")->select('id')))
                ->orderByDesc('last_activity_at')->limit(2)->pluck('id')->all();
            $ids = array_merge($ids, $hit);
        }
        $ids = array_values(array_unique(array_filter($ids, fn ($i) => $i !== $exclude)));
        $ids = Lead::visibleTo($user)->whereIn('id', $ids)->pluck('id')->all();

        // Leads with AI switched off are read like any other; LeadContext marks them read-only and cleanActions drops actions on them.
        return array_slice($ids, 0, 3);
    }

    /** Keep only well-formed actions on leads this person can see. */
    public static function cleanActions(array $actions, User $user): array
    {
        $out = [];
        foreach (array_slice($actions, 0, 6) as $a) {
            if (! is_array($a) || ! in_array($a['type'] ?? '', self::ACTIONS, true) || empty($a['lead_id'])) {
                continue;
            }
            $leadId = (int) $a['lead_id'];
            if (! Pro::canSee($leadId, $user)) {
                continue;
            }
            // AI switched off for the lead: AI suggests nothing on it (answers and summaries only).
            if (! \App\Services\LeadAi::enabled($leadId)) {
                continue;
            }
            $a['lead_id'] = $leadId;
            $a['lead_title'] = DB::table('leads')->where('id', $leadId)->value('title');
            if ($a['type'] === 'move_stage') {
                $pipe = DB::table('leads')->where('id', $leadId)->value('pipeline_id');
                $stage = DB::table('pipleline_stages')->where('id', (int) ($a['stage_id'] ?? 0))->where('pipeline_id', $pipe)->value('name');
                if (! $stage) {
                    continue;
                }
                $a['stage_name'] = $stage;
            }
            if ($a['type'] === 'create_task') {
                try {
                    $a['due'] = \Illuminate\Support\Carbon::parse($a['due'] ?? now()->addDay()->setTime(11, 0))->format('Y-m-d H:i');
                } catch (\Throwable $e) {
                    $a['due'] = now()->addDay()->setTime(11, 0)->format('Y-m-d H:i');
                }
                $a['title'] = mb_substr(trim((string) ($a['title'] ?? 'Follow up')), 0, 250);
            }
            if (in_array($a['type'], ['add_note', 'whatsapp_draft'], true)) {
                $a['text'] = mb_substr(trim((string) ($a['text'] ?? '')), 0, 2000);
                if ($a['text'] === '') {
                    continue;
                }
            }
            $out[] = $a;
        }

        return array_slice($out, 0, 4);
    }

    /** Runs a confirmed action. Returns a short result line. */
    public static function run(User $user, array $a): string
    {
        abort_unless(\App\Services\LeadAi::enabled((int) ($a['lead_id'] ?? 0)), 422, 'AI is switched off for this lead, so AI suggestions are not applied.');
        $a = self::cleanActions([$a], $user)[0] ?? null;
        abort_unless($a, 422, 'This action is not possible for this lead.');
        $leadId = $a['lead_id'];
        switch ($a['type']) {
            case 'create_task':
                DB::table('lead_reminders')->insert(['lead_id' => $leadId, 'pipeline_id' => DB::table('leads')->where('id', $leadId)->value('pipeline_id'),
                    'created_by' => $user->id, 'remind_at' => $a['due'], 'details' => $a['title'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                Pro::history($leadId, (int) $user->id, 'Reminder Added', 'Task "'.$a['title'].'" due '.\Illuminate\Support\Carbon::parse($a['due'])->format('d M, h:i A').' (suggested by AI).');

                return 'Task added for '.\Illuminate\Support\Carbon::parse($a['due'])->format('d M, h:i A').'.';
            case 'move_stage':
                $lead = Lead::findOrFail($leadId);
                $from = DB::table('pipleline_stages')->where('id', $lead->stage_id)->value('name');
                $lead->stage_id = (int) $a['stage_id'];
                $lead->save();   // model events: stage automations and Salesbot triggers still run
                Pro::history($leadId, (int) $user->id, 'stage_changed', 'Stage changed from "'.$from.'" to "'.$a['stage_name'].'"'.(! empty($a['reason']) ? ': '.$a['reason'] : '').' (suggested by AI).');

                return 'Moved to '.$a['stage_name'].'.';
            case 'add_note':
                $lead = DB::table('leads')->where('id', $leadId)->first(['contact_id', 'pipeline_id']);
                $noteId = DB::table('notes')->insertGetId(['lead_id' => $leadId, 'contact_id' => $lead->contact_id, 'pipeline_id' => $lead->pipeline_id, 'created_by' => $user->id,
                    'note' => $a['text'], 'created_at' => now(), 'updated_at' => now()]);
                \App\BulkGate\Changes\Raw::created(\App\Models\Notes::class, (int) $noteId);
                Activity::touch($leadId);

                return 'Note added.';
        }

        return 'Done.';
    }
}
