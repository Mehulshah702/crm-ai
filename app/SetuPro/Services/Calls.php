<?php

namespace App\SetuPro\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Phone calls from the telecaller app (or "Simulate a call").
 * A known number is matched to its lead anywhere in the company; a new number becomes a lead in the
 * employee's incoming stage. Recordings are transcribed and summarised by AI, which also suggests next steps.
 */
class Calls
{
    /** @return array [call row, lead id, 'matched'|'created'|'none'] */
    public static function log(User $user, array $d, bool $test = false): array
    {
        $adminId = Pro::adminId($user);
        $phone = trim((string) $d['phone']);
        $key = Pro::phoneKey($phone);
        abort_unless($key, 422, 'A valid phone number is needed.');
        $started = isset($d['started_at']) ? Carbon::parse($d['started_at']) : now();
        $direction = in_array($d['direction'] ?? '', ['in', 'incoming', 'inbound'], true) ? 'in' : 'out';
        $status = in_array($d['status'] ?? 'answered', ['answered', 'missed', 'rejected', 'busy', 'failed', 'no_answer'], true) ? ($d['status'] ?? 'answered') : 'answered';

        $existing = ! empty($d['external_id']) ? DB::table('setu_calls')->where('admin_id', $adminId)->where('external_id', $d['external_id'])->first() : null;

        // the lead: the caller's own first, then anyone's (duplicate control decides who is told)
        $lead = self::findLead($adminId, $key, (int) $user->id);
        $result = $lead ? 'matched' : 'none';
        $leadId = $lead->id ?? null;
        if (! $leadId && ($d['create_lead'] ?? true)) {
            $leadId = self::createLead($user, $phone, $d['name'] ?? null, $direction);
            $result = $leadId ? 'created' : 'none';
        }

        $row = [
            'admin_id' => $adminId, 'lead_id' => $leadId, 'user_id' => $user->id, 'external_id' => $d['external_id'] ?? null,
            'direction' => $direction, 'status' => $status, 'phone' => mb_substr($phone, 0, 30), 'started_at' => $started,
            'duration_sec' => max(0, (int) ($d['duration'] ?? 0)), 'is_test' => $test, 'created_lead' => $result === 'created', 'updated_at' => now(),
        ];
        if ($existing) {
            DB::table('setu_calls')->where('id', $existing->id)->update($row);
            $id = $existing->id;
        } else {
            $id = DB::table('setu_calls')->insertGetId($row + ['created_at' => now()]);
            \App\BulkGate\Changes\CallChanges::setuCall((int) $id);
        }
        if (! empty($d['transcript'])) {      // the app (or a test) may send its own transcript
            DB::table('setu_calls')->where('id', $id)->update(['transcript' => mb_substr($d['transcript'], 0, 200000), 'ai_status' => 'pending']);
        }

        if ($leadId) {
            if ($status === 'answered' && $row['duration_sec'] > 0 && ! $test) {
                \App\Services\CallFollowupAutoCloser::callConnected((int) $leadId, $started, 'Setu Pro app', (int) $user->id);
            }
            Activity::touch($leadId, $started);
            Duplicates::touched($leadId, (int) $user->id, 'call');
            if ($status === 'missed' && $direction === 'in') {
                Pro::notify($adminId, $leadId, 'missed_call', 'Missed call from '.(DB::table('leads')->where('id', $leadId)->value('title')),
                    'Call back '.$phone.'. Missed at '.$started->timezone(config('setupro.timezone'))->format('h:i A').'.', [$user->id], Pro::leadUrl($leadId));
            }
        }

        return [DB::table('setu_calls')->find($id), $leadId, $result];
    }

    private static function findLead(int $adminId, string $key, int $userId): ?object
    {
        $contactIds = DB::table('contact_company_phones')->join('contacts', 'contacts.id', '=', 'contact_company_phones.contact_id')
            ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
            ->whereRaw(Pro::phoneSql('contact_company_phones.phone').' = ?', [$key])->limit(30)->pluck('contacts.id');
        if ($contactIds->isEmpty()) {
            return null;
        }

        return DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')->whereIn('contact_id', $contactIds)
            ->orderByRaw('assigned_to = ? DESC', [$userId])->orderByRaw("status = 'open' DESC")->orderByDesc('last_activity_at')->first();
    }

    /** Where this employee's new callers go: their own route, else a stage named "Incoming…" in their pipeline, else its first stage. */
    public static function route(User $user): ?array
    {
        $adminId = Pro::adminId($user);
        $r = DB::table('setu_call_routes')->where('user_id', $user->id)->first();
        if ($r && DB::table('pipleline_stages')->where('id', $r->stage_id)->where('pipeline_id', $r->pipeline_id)->exists()) {
            return [(int) $r->pipeline_id, (int) $r->stage_id];
        }
        $pipelineId = DB::table('pipeline_responsibles')->where('responsible_id', $user->id)->orderBy('id')->value('pipeline_id')
            ?: DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->orderBy('id')->value('id');
        if (! $pipelineId) {
            return null;
        }
        $stageId = DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->where('name', 'like', '%incoming%')->orderBy('position')->value('id')
            ?: DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->orderBy('position')->orderBy('id')->value('id');

        return $stageId ? [(int) $pipelineId, (int) $stageId] : null;
    }

    private static function createLead(User $user, string $phone, ?string $name, string $direction): ?int
    {
        $route = self::route($user);
        if (! $route) {
            return null;
        }
        [$pipelineId, $stageId] = $route;
        $adminId = Pro::adminId($user);
        $d = Pro::digits($phone);
        $intl = '+'.(strlen($d) === 10 ? '91'.$d : ltrim($d, '0'));

        // One lead per number in a project: the call joins the existing lead.
        [$dup] = \App\Services\LeadDuplicateGuard::find((int) $adminId, [$intl]);
        if ($dup) {
            return (int) $dup->id;
        }
        $label = trim((string) $name) ?: $intl;
        $now = now();
        $sourceId = DB::table('sources')->where('admin_id', $adminId)->whereRaw('LOWER(name) = ?', ['phone call'])->value('id')
            ?: DB::table('sources')->insertGetId(['name' => 'Phone call', 'admin_id' => $adminId, 'created_by' => $user->id, 'created_at' => $now, 'updated_at' => $now]);

        $leadId = DB::transaction(function () use ($label, $intl, $adminId, $user, $now, $pipelineId, $stageId, $sourceId, $direction) {
            $contactId = DB::table('contacts')->insertGetId(['name' => mb_substr($label, 0, 250), 'created_by' => $user->id, 'responsible_to' => $user->id,
                'admin_id' => $adminId, 'source_id' => $sourceId, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('contact_company_phones')->insert(['contact_id' => $contactId, 'phone' => $intl, 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
            $leadId = DB::table('leads')->insertGetId(['title' => mb_substr($label, 0, 250), 'contact_id' => $contactId, 'source_id' => $sourceId,
                'pipeline_id' => $pipelineId, 'stage_id' => $stageId, 'assigned_to' => $user->id, 'admin_id' => $adminId, 'status' => 'open',
                'created_at' => $now, 'updated_at' => $now, 'last_activity_at' => $now]);
            DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $user->id, 'action' => 'Lead Created',
                'description' => ($direction === 'in' ? 'New caller' : 'New number called').' — lead created from a phone call with '.$user->name.'.',
                'meta' => json_encode(['source' => 'setu-pro-call']), 'created_at' => $now, 'updated_at' => $now]);
            \App\BulkGate\Changes\Raw::created(\App\Models\Contact::class, $contactId);
            \App\BulkGate\Changes\Raw::created(\App\Models\Lead::class, $leadId);

            return $leadId;
        });
        \App\Social\Services\LeadMaker::tag($leadId, $adminId, [$direction === 'in' ? 'Incoming call' : 'Outgoing call'], (int) $user->id);
        Pro::notify($adminId, $leadId, 'call_new_lead', 'New lead from a call: '.$label,
            'Added to '.DB::table('pipleline_stages')->where('id', $stageId)->value('name').'. Open it to add the name and details.', [$user->id], Pro::leadUrl($leadId));

        return $leadId;
    }

    public static function storeRecording(object $call, \Illuminate\Http\UploadedFile $file): void
    {
        $dir = config('setupro.recordings_dir').'/'.$call->admin_id.'/'.now()->format('Y/m');
        $name = $call->id.'-'.substr(sha1($file->getClientOriginalName().microtime()), 0, 10).'.'.($file->getClientOriginalExtension() ?: 'mp3');
        $path = $file->storeAs($dir, $name, config('setupro.recordings_disk'));
        DB::table('setu_calls')->where('id', $call->id)->update(['recording_path' => $path, 'recording_mime' => $file->getMimeType() ?: 'audio/mpeg',
            'ai_status' => 'pending', 'ai_error' => null, 'updated_at' => now()]);
    }

    /** Transcribe (when needed), summarise, suggest actions, tell the employee. */
    public static function analyse(int $callId): void
    {
        $call = DB::table('setu_calls')->find($callId);
        if (! $call || ! in_array($call->ai_status, ['pending', 'failed'], true)) {
            return;
        }
        $co = (int) $call->admin_id;
        if (! Ai::ready($co) || ! Ai::feature('call_summary', $co)) {
            DB::table('setu_calls')->where('id', $callId)->update(['ai_status' => 'off', 'ai_error' => Ai::ready($co) ? 'Call summaries are switched off in Integrations → Setu AI.' : Ai::whyNotReady($co)]);

            return;
        }
        // AI switched off for the lead: the call is still transcribed and summarised (read-only); Assistant::cleanActions
        // then drops any suggested next steps for it.
        try {
            $transcript = $call->transcript;
            if (! $transcript && $call->recording_path) {
                if (! Ai::transcribeReady($co)) {
                    DB::table('setu_calls')->where('id', $callId)->update(['ai_status' => 'off', 'ai_error' => 'Recording saved. To get a summary, connect recording-to-text in Integrations → Setu AI.']);

                    return;
                }
                $abs = Storage::disk(config('setupro.recordings_disk'))->path($call->recording_path);
                $transcript = Ai::transcribe($abs, $call->recording_mime ?: 'audio/mpeg', $co);
                DB::table('setu_calls')->where('id', $callId)->update(['transcript' => $transcript]);
            }
            if (! $transcript) {
                DB::table('setu_calls')->where('id', $callId)->update(['ai_status' => 'none']);

                return;
            }
            $user = \App\Models\User::find($call->user_id);
            $leadText = $call->lead_id ? LeadContext::text((int) $call->lead_id, 40) : 'No lead yet.';
            $out = Ai::json([
                ['role' => 'system', 'content' => 'You analyse sales phone calls for an Indian business in SetuCRM. The transcript may be Hindi, Gujarati, English or mixed; write in simple English. '
                    .'Answer with one JSON object: {"summary": "3-5 short sentences: what the customer wants, what was agreed", '
                    .'"customer_name": "name if said, else empty", "requirements": ["product / quantity / location / budget mentioned"], '
                    .'"sentiment": "positive|neutral|negative", "interest": "hot|warm|cold", '
                    .'"actions": [{"type":"create_task","lead_id":ID,"title":"...","due":"YYYY-MM-DD HH:MM"} or {"type":"move_stage","lead_id":ID,"stage_id":ID,"reason":"..."} or {"type":"whatsapp_draft","lead_id":ID,"text":"..."}], '
                    .'"question": "one short question to ask the salesperson about what to do next"}. Use only lead and stage ids from the lead details. Today: '.now()->timezone(config('setupro.timezone'))->format('d M Y H:i').'.'],
                ['role' => 'user', 'content' => "Call: ".($call->direction === 'in' ? 'incoming' : 'outgoing').", {$call->status}, ".gmdate('i:s', (int) $call->duration_sec)." with ".Pro::userName($call->user_id)
                    ."\n\nLEAD DETAILS\n{$leadText}\n\nTRANSCRIPT\n".mb_substr($transcript, 0, 40000)],
            ], 900, $co);
            $actions = $user && $call->lead_id ? Assistant::cleanActions((array) ($out['actions'] ?? []), $user) : [];
            $summary = trim((string) ($out['summary'] ?? ''));
            DB::table('setu_calls')->where('id', $callId)->update(['summary' => $summary ?: null, 'ai_status' => 'done', 'ai_error' => null,
                'ai' => json_encode(['requirements' => (array) ($out['requirements'] ?? []), 'sentiment' => $out['sentiment'] ?? null, 'interest' => $out['interest'] ?? null,
                    'customer_name' => $out['customer_name'] ?? null, 'question' => $out['question'] ?? null, 'actions' => $actions]), 'updated_at' => now()]);
            if ($call->lead_id) {
                Activity::touch((int) $call->lead_id);
                Pro::notify((int) $call->admin_id, (int) $call->lead_id, 'call_summary', 'Call summary ready: '.DB::table('leads')->where('id', $call->lead_id)->value('title'),
                    mb_substr($summary, 0, 300).($actions ? ' — AI suggests '.count($actions).' next step'.(count($actions) > 1 ? 's' : '').'.' : ''), [$call->user_id], Pro::leadUrl((int) $call->lead_id));
            }
        } catch (\Throwable $e) {
            DB::table('setu_calls')->where('id', $callId)->update(['ai_status' => 'failed', 'ai_error' => mb_substr($e->getMessage(), 0, 490)]);
        }
    }

    public static function present(object $c, ?User $viewer = null): array
    {
        $ai = json_decode((string) $c->ai, true) ?: [];

        return [
            'id' => $c->id, 'direction' => $c->direction, 'status' => $c->status, 'phone' => $c->phone, 'user' => Pro::userName($c->user_id),
            'time' => Carbon::parse($c->started_at ?: $c->created_at)->toIso8601String(), 'duration' => (int) $c->duration_sec,
            'recording' => $c->recording_path ? url('pro/calls/'.$c->id.'/recording') : null,
            'summary' => $c->summary, 'transcript' => $c->transcript, 'ai_status' => $c->ai_status, 'ai_error' => $c->ai_error,
            'requirements' => $ai['requirements'] ?? [], 'interest' => $ai['interest'] ?? null, 'sentiment' => $ai['sentiment'] ?? null,
            'question' => $ai['question'] ?? null, 'actions' => $ai['actions'] ?? [], 'done_actions' => $ai['done'] ?? [], 'is_test' => (bool) $c->is_test,
        ];
    }
}
