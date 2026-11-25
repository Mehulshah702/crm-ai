<?php

namespace App\CallFollowups\Telecaller;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends a company's call and WhatsApp follow-ups to the Telecaller app (POST /api/v1/crm/follow-ups on the Telecaller
 * server), so the assigned representative sees them in the app and managers on the dashboard.
 *
 * One row per follow-up in telecaller_followup_sync. The Followup observer marks a row dirty the moment
 * a follow-up changes; the one-minute command also compares what Telecaller last got with what the
 * database says now (a fingerprint), because several SetuCRM paths change follow-ups with bulk updates
 * that fire no model event. SetuCRM is the source of truth; Telecaller mirrors. docs/call-followups.md.
 */
class Pusher
{
    /** Follow-up types Telecaller shows: a call to place, or a WhatsApp message to send. */
    public const CHANNELS = ['call', 'whatsapp'];

    /** Follow-ups the open set reaches: due within this many days. */
    public const HORIZON_DAYS = 7;

    private const BATCH = 50;

    private static int $muted = 0;

    /** @var array<int, bool> per request: does this company push? */
    private static array $enabled = [];

    /** Run $fn without marking anything dirty: for changes that arrive FROM Telecaller. */
    public static function muted(callable $fn)
    {
        self::$muted++;
        try {
            return $fn();
        } finally {
            self::$muted--;
        }
    }

    public static function forgetCache(): void
    {
        self::$enabled = [];
    }

    public static function enabledFor(int $adminId): bool
    {
        return self::$enabled[$adminId] ??= (bool) DB::table('telecaller_settings')
            ->where('admin_id', $adminId)->where('enabled', true)->where('push_followups', true)->exists()
            && (string) config('telecaller.api_url') !== '' && (string) config('telecaller.api_token') !== '';
    }

    /** The follow-up changed: queue it, unless it is not one Telecaller should have. */
    public function touch(Followup $followup): void
    {
        if (self::$muted || ! in_array($followup->type, self::CHANNELS, true) || $followup->source === Followup::SOURCE_TELECALLER) {
            return;
        }
        $adminId = (int) Lead::withoutGlobalScopes()->withTrashed()->whereKey($followup->lead_id)->value('admin_id');
        if (! $adminId || ! self::enabledFor($adminId)) {
            return;
        }
        $known = DB::table('telecaller_followup_sync')->where('followup_id', $followup->id)->exists();
        // A follow-up Telecaller has never heard of is only worth sending while it still needs doing...
        if (! $known && ! in_array($followup->status, Followup::OPEN, true)) {
            return;
        }
        // ...and once it is due within the horizon: one further out waits (the one-minute catch-up queues it when its time comes),
        // so what Telecaller shows is the same whether a follow-up was just created or found by the catch-up.
        if (! $known && Carbon::parse($followup->followup_date)->gt(now()->addDays(self::HORIZON_DAYS))) {
            return;
        }
        $this->queue($adminId, [(int) $followup->id]);
    }

    /** @param int[] $ids */
    public function queue(int $adminId, array $ids): void
    {
        foreach ($ids as $id) {
            $row = DB::table('telecaller_followup_sync')->where('followup_id', $id)->first();
            if ($row) {
                DB::table('telecaller_followup_sync')->where('id', $row->id)->update(['status' => 'dirty', 'next_attempt_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('telecaller_followup_sync')->insert([
                    'admin_id' => $adminId, 'followup_id' => $id, 'status' => 'dirty', 'next_attempt_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    // ------------------------------------------------------------------------------------- one run

    /**
     * The one-minute run: find follow-ups whose fingerprint changed, then send what is dirty.
     *
     * @return array{queued: int, sent: int, failed: int}
     */
    public function run(): array
    {
        self::forgetCache();
        $queued = 0;
        $sent = 0;
        $failed = 0;

        $admins = DB::table('telecaller_settings')->where('enabled', true)->where('push_followups', true)->pluck('admin_id');
        foreach ($admins as $adminId) {
            if (! self::enabledFor((int) $adminId)) {
                continue;
            }
            $queued += $this->catchUp((int) $adminId);
        }
        foreach ($this->dueAdmins() as $adminId) {
            [$s, $f] = $this->sendFor((int) $adminId);
            $sent += $s;
            $failed += $f;
        }

        return ['queued' => $queued, 'sent' => $sent, 'failed' => $failed];
    }

    /** Queue every follow-up whose fingerprint differs from the one Telecaller last accepted. */
    public function catchUp(int $adminId): int
    {
        $current = $this->fingerprints($adminId);
        if (! $current) {
            return 0;
        }
        $known = DB::table('telecaller_followup_sync')->whereIn('followup_id', array_keys($current))
            ->get(['followup_id', 'status', 'payload_hash'])->keyBy('followup_id');

        $changed = [];
        foreach ($current as $id => $hash) {
            $row = $known->get($id);
            if (! $row || (in_array($row->status, ['sent', 'skipped'], true) && $row->payload_hash !== $hash)) {
                $changed[] = $id;
            }
        }
        $this->queue($adminId, $changed);

        return count($changed);
    }

    /**
     * id => fingerprint of what Telecaller shows, for the follow-ups it should have: open ones due soon,
     * and any that changed lately (so a completion reaches Telecaller). Cheap: no payloads are built.
     */
    public function fingerprints(int $adminId, ?array $onlyIds = null): array
    {
        $rows = DB::table('followups as f')
            ->join('leads as l', 'l.id', '=', 'f.lead_id')
            ->where('l.admin_id', $adminId)->whereNull('l.deleted_at')
            ->whereIn('f.type', self::CHANNELS)
            ->where(fn ($q) => $q->whereNull('f.source')->orWhere('f.source', '!=', Followup::SOURCE_TELECALLER))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('telecaller_links as t')->whereColumn('t.followup_id', 'f.id'))
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('f.id', $onlyIds), fn ($q) => $q->where(function ($q) {
                $q->where(fn ($o) => $o->whereIn('f.status', Followup::OPEN)->where('f.followup_date', '<=', now()->addDays(self::HORIZON_DAYS)))
                    ->orWhere(fn ($r) => $r->where('f.updated_at', '>=', now()->subDays(2))
                        ->whereExists(fn ($s) => $s->select(DB::raw(1))->from('telecaller_followup_sync as s')->whereColumn('s.followup_id', 'f.id')));
            }))
            ->orderBy('f.id')->limit($onlyIds === null ? 1000 : 10000)
            ->get(['f.id', 'f.type', 'f.link', 'f.status', 'f.followup_date', 'f.title', 'f.description', 'f.priority', 'f.attempt_no', 'f.source', 'f.rule_id',
                'f.assign_reason', 'f.assigned_by', DB::raw('COALESCE(f.assigned_to, l.assigned_to) AS who'), 'l.stage_id', 'l.pipeline_id']);

        $out = [];
        foreach ($rows as $r) {
            $parts = [
                $r->status, (string) $r->followup_date, $r->title, $r->description, $r->priority, $r->attempt_no, $r->source,
                $r->rule_id, $r->assign_reason, $r->assigned_by, $r->who, $r->stage_id, $r->pipeline_id,
            ];
            // Only WhatsApp follow-ups add to the fingerprint, so those of calls (already sent) keep theirs and are not sent again.
            if ($r->type !== 'call') {
                array_push($parts, $r->type, $r->link);
            }
            $out[(int) $r->id] = sha1(json_encode($parts));
        }

        return $out;
    }

    // ------------------------------------------------------------------------------------ sending

    private function dueAdmins()
    {
        return DB::table('telecaller_followup_sync')->whereIn('status', ['dirty', 'failed'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->distinct()->pluck('admin_id');
    }

    /** @return array{0: int, 1: int} sent, failed */
    private function sendFor(int $adminId): array
    {
        $sent = 0;
        $failed = 0;
        for ($round = 0; $round < 4; $round++) {
            $rows = DB::table('telecaller_followup_sync')->where('admin_id', $adminId)->whereIn('status', ['dirty', 'failed'])
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                ->orderBy('id')->limit(self::BATCH)->get();
            if ($rows->isEmpty()) {
                break;
            }
            [$s, $f] = $this->sendBatch($adminId, $rows);
            $sent += $s;
            $failed += $f;
            if ($f === $rows->count()) {
                break;   // Telecaller is not answering: try again next minute, with a back-off
            }
        }

        return [$sent, $failed];
    }

    /** @return array{0: int, 1: int} */
    private function sendBatch(int $adminId, $rows): array
    {
        $ids = $rows->pluck('followup_id')->map(fn ($i) => (int) $i)->all();
        $followups = Followup::with(['lead' => fn ($q) => $q->withoutGlobalScopes()->withTrashed(), 'lead.contact', 'lead.pipeline', 'lead.stage', 'assignee'])
            ->whereIn('id', $ids)->get()->keyBy('id');
        $prints = $this->fingerprints($adminId, $ids);

        $items = [];
        foreach ($ids as $id) {
            $f = $followups->get($id);
            if (! $f || ! $f->lead || ! isset($prints[$id])) {
                // Gone, or no longer something Telecaller should show: nothing more to send for it.
                DB::table('telecaller_followup_sync')->where('followup_id', $id)->update(['status' => 'skipped', 'updated_at' => now()]);
                continue;
            }
            $items[$id] = $this->payload($f);
        }
        if (! $items) {
            return [0, 0];
        }

        $email = User::whereKey($adminId)->value('email');
        $body = json_encode([
            'event_id' => (string) Str::uuid(),
            'sent_at' => now()->toIso8601String(),
            'company' => ['setucrm_admin_email' => $email],
            'follow_ups' => array_values($items),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->post($body);
        $sent = 0;
        $failed = 0;

        if (! $response['ok']) {
            foreach (array_keys($items) as $id) {
                $this->fail($id, $response['error'], $response['status']);
                $failed++;
            }

            return [0, $failed];
        }
        $results = collect($response['json']['results'] ?? [])->keyBy(fn ($r) => (int) ($r['id'] ?? 0));
        foreach ($items as $id => $_) {
            $r = $results->get($id);
            if ($r && in_array($r['result'] ?? '', ['created', 'updated', 'ignored'], true)) {
                DB::table('telecaller_followup_sync')->where('followup_id', $id)->update([
                    'status' => 'sent', 'payload_hash' => $prints[$id], 'telecaller_task_id' => $r['task_id'] ?? null,
                    'attempts' => 0, 'next_attempt_at' => null, 'response_status' => $response['status'], 'last_error' => null,
                    'sent_at' => now(), 'updated_at' => now(),
                ]);
                $sent++;
            } else {
                $this->fail($id, $r['error'] ?? 'Telecaller did not answer for this follow-up.', $response['status']);
                $failed++;
            }
        }

        return [$sent, $failed];
    }

    private function fail(int $followupId, string $error, ?int $status): void
    {
        $row = DB::table('telecaller_followup_sync')->where('followup_id', $followupId)->first();
        $attempts = ((int) ($row->attempts ?? 0)) + 1;
        // 1, 2, 4 … minutes, then every 6 hours at most.
        $wait = min(360, 2 ** min($attempts - 1, 9));
        DB::table('telecaller_followup_sync')->where('followup_id', $followupId)->update([
            'status' => 'failed', 'attempts' => $attempts, 'next_attempt_at' => now()->addMinutes($wait),
            'response_status' => $status, 'last_error' => mb_substr($error, 0, 500), 'updated_at' => now(),
        ]);
    }

    /** @return array{ok: bool, status: ?int, json: ?array, error: string} */
    private function post(string $body): array
    {
        return app(Client::class)->post('/api/v1/crm/follow-ups', $body);
    }

    // ------------------------------------------------------------------------------------ payload

    /** One follow-up as the Telecaller contract wants it (docs/call-followups.md). */
    public function payload(Followup $f): array
    {
        $lead = $f->lead;
        $contact = $lead->contact;
        $owner = $f->assignee ?? ($lead->assigned_to ? User::find($lead->assigned_to) : null);
        $phones = $contact ? $contact->phones()->pluck('phone')->filter()->values()->all() : [];

        return [
            'id' => (int) $f->id,
            'updated_at' => ($f->updated_at ?? now())->toIso8601String(),
            'status' => $f->status,
            'channel' => $f->type === 'whatsapp' ? 'whatsapp' : 'call',
            // The text to send, for a WhatsApp follow-up an auto rule booked; null for calls and for hand-made ones (their description is a note).
            'message' => $f->whatsappMessage(),
            'link' => $f->type === 'whatsapp' ? ($f->link ?: null) : null,
            'title' => $f->title,
            'description' => $f->description,
            'priority' => $f->priority,
            'due_at' => Carbon::parse($f->followup_date)->toIso8601String(),
            'attempt_no' => $f->attempt_no,
            'kind' => $f->source ?: ($f->is_manual ? 'manual' : 'stage'),
            'rule_name' => $f->rule_id ? DB::table('call_followup_rules')->where('id', $f->rule_id)->value('name') : null,
            'assign_reason' => $f->assign_reason,
            'assigned_by' => $f->assigned_by,
            'lead' => [
                'id' => (int) $lead->id,
                'title' => $lead->title,
                'contact_name' => $contact?->name,
                'phones' => $phones,
                'pipeline' => $lead->pipeline?->name,
                'stage' => $lead->stage?->name,
            ],
            'assignee' => $owner ? ['id' => (int) $owner->id, 'name' => $owner->name, 'phone' => $owner->phone] : null,
        ];
    }
}
