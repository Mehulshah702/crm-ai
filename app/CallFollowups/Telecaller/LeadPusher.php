<?php

namespace App\CallFollowups\Telecaller;

use App\Models\Lead;
use App\Models\User;
use App\Telecaller\Models\TelecallerSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends a company's pipeline leads to the Telecaller app (POST /api/v1/crm/leads on the Telecaller server), so the
 * people who call see the same customers, stages and owners as SetuCRM. SetuCRM is the source of truth for what it
 * sends; what a representative does in Telecaller (status, notes, a manager's reassignment) still comes back through
 * Telecaller's own lead.* events (app/Telecaller/Services/Receiver). docs/telecaller-lead-sync.md.
 *
 * One row per lead in telecaller_lead_sync. Three things put a lead in the queue:
 *  - the observers (a lead or its contact changed),
 *  - the catch-up every minute (a lead Telecaller has never heard of; a lead changed by a bulk update that fired no model
 *    event, found by its updated_at since the last catch-up),
 *  - `telecaller:sync-leads --full` (everything, e.g. after switching the sync on, and every night).
 * Whatever is queued is compared at send time with what Telecaller last accepted (a hash of the payload): nothing that
 * did not change is sent again.
 *
 * The status is sent only when the lead's STAGE changed since Telecaller last heard of it, so a status a representative
 * chose in Telecaller ("Follow-up") is not put back by an unrelated edit here.
 */
class LeadPusher
{
    /** Telecaller takes up to 100 leads a request. */
    private const BATCH = 100;

    /** Requests per company per run: 1000 leads a minute. */
    private const ROUNDS = 10;

    private static int $muted = 0;

    /** @var array<int, bool> per request: does this company push leads? */
    private static array $enabled = [];

    private static ?bool $any = null;

    /** Run $fn without queueing anything: for changes that arrive FROM Telecaller. */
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
        self::$any = null;
    }

    /** Does any company push leads? One cheap check per request, so contact imports cost nothing when nobody does. */
    private static function anyoneEnabled(): bool
    {
        return self::$any ??= DB::table('telecaller_settings')->where('enabled', true)->where('push_leads', true)->exists() && Client::configured();
    }

    public static function enabledFor(int $adminId): bool
    {
        return self::$enabled[$adminId] ??= (bool) DB::table('telecaller_settings')
            ->where('admin_id', $adminId)->where('enabled', true)->where('push_leads', true)->exists()
            && Client::configured();
    }

    // ----------------------------------------------------------------------------------- queueing

    /** The lead was created, changed, deleted or restored. */
    public function touchLead(Lead $lead): void
    {
        if (self::$muted || ! $lead->admin_id || ! self::enabledFor((int) $lead->admin_id)) {
            return;
        }
        $this->queue((int) $lead->admin_id, [(int) $lead->id]);
    }

    /** The contact (name, address) or one of its phones, e-mails or companies changed: its leads carry that. */
    public function touchContact(int $contactId): void
    {
        if (self::$muted || ! self::anyoneEnabled()) {
            return;
        }
        $byAdmin = Lead::withoutGlobalScopes()->where('contact_id', $contactId)->get(['id', 'admin_id'])->groupBy('admin_id');
        foreach ($byAdmin as $adminId => $leads) {
            if ($adminId && self::enabledFor((int) $adminId)) {
                $this->queue((int) $adminId, $leads->pluck('id')->all());
            }
        }
    }

    /** @param int[] $ids */
    public function queue(int $adminId, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return;
        }
        $now = now();
        foreach (array_chunk($ids, 1000) as $chunk) {
            DB::table('telecaller_lead_sync')->insertOrIgnore(array_map(fn ($id) => [
                'admin_id' => $adminId, 'lead_id' => $id, 'status' => 'dirty', 'next_attempt_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
            DB::table('telecaller_lead_sync')->whereIn('lead_id', $chunk)->update(['status' => 'dirty', 'next_attempt_at' => $now, 'updated_at' => $now]);
        }
    }

    // --------------------------------------------------------------------------------------- one run

    /**
     * The one-minute run: queue what the catch-up finds, then send what is dirty.
     *
     * @return array{queued: int, sent: int, failed: int}
     */
    public function run(): array
    {
        self::forgetCache();
        $queued = 0;
        $sent = 0;
        $failed = 0;

        foreach (DB::table('telecaller_settings')->where('enabled', true)->where('push_leads', true)->pluck('admin_id') as $adminId) {
            if (self::enabledFor((int) $adminId)) {
                $queued += $this->catchUp((int) $adminId);
            }
        }

        // One sender at a time: the every-minute command, the nightly --full and a hand-run command must not send the same
        // lead together (Telecaller would see two "new" leads for one number). Whoever finds it taken leaves the rest to it.
        $lock = Cache::lock('telecaller_lead_push', 600);
        if (! $lock->get()) {
            return ['queued' => $queued, 'sent' => 0, 'failed' => 0];
        }
        try {
            foreach ($this->dueAdmins() as $adminId) {
                if (! self::enabledFor((int) $adminId)) {
                    continue;
                }
                [$s, $f] = $this->sendFor((int) $adminId);
                $sent += $s;
                $failed += $f;
            }
        } finally {
            $lock->release();
        }

        return ['queued' => $queued, 'sent' => $sent, 'failed' => $failed];
    }

    /**
     * Queue the leads Telecaller may be missing or out of date on.
     *
     * @param  bool  $full  look at every lead, not only the ones changed since the last catch-up
     * @param  bool  $resend  also forget what Telecaller accepted, so every lead goes out again WITH its status
     */
    public function catchUp(int $adminId, bool $full = false, bool $resend = false): int
    {
        $key = 'telecaller_lead_catchup:'.$adminId;
        $since = $full ? null : (Cache::get($key) ?? now()->subDay());
        $ranAt = now();
        $queued = 0;

        if ($resend) {
            DB::table('telecaller_lead_sync')->where('admin_id', $adminId)->update(['payload_hash' => null, 'stage_id' => null]);
        }

        // 1. Leads Telecaller has never been sent (not deleted ones: it never had them).
        $this->leads($adminId)->whereNull('leads.deleted_at')
            ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('telecaller_lead_sync as t')->whereColumn('t.lead_id', 'leads.id'))
            ->chunkById(2000, function ($leads) use ($adminId, &$queued) {
                $this->queue($adminId, $leads->pluck('id')->all());
                $queued += $leads->count();
            }, 'leads.id', 'id');

        // 2. Leads Telecaller has, changed since the last catch-up (all of them on a full run, or a resend). A row that is already
        //    waiting (dirty) or backing off after a failure (failed) is not touched: it will be sent with fresh data anyway.
        $this->leads($adminId)
            ->whereExists(fn ($s) => $s->select(DB::raw(1))->from('telecaller_lead_sync as t')->whereColumn('t.lead_id', 'leads.id')->whereIn('t.status', ['sent', 'skipped']))
            ->when(! $full, fn ($q) => $q->where(fn ($w) => $w->where('leads.updated_at', '>=', $since->copy()->subMinute())
                ->orWhere('leads.deleted_at', '>=', $since->copy()->subMinute())))
            ->chunkById(2000, function ($leads) use ($adminId, &$queued) {
                $this->queue($adminId, $leads->pluck('id')->all());
                $queued += $leads->count();
            }, 'leads.id', 'id');

        if (! $full) {
            Cache::put($key, $ranAt, now()->addDays(30));
        }

        return $queued;
    }

    /** A company's leads (deleted ones included, Data Source mirror pipelines left out). */
    private function leads(int $adminId)
    {
        return Lead::withoutGlobalScopes()->withTrashed()->where('leads.admin_id', $adminId)
            ->whereNotIn('leads.pipeline_id', fn ($q) => $q->select('id')->from('pipelines')->whereNotNull('datasource_pipeline_id'));
    }

    // ------------------------------------------------------------------------------------- sending

    private function dueAdmins()
    {
        return DB::table('telecaller_lead_sync')->whereIn('status', ['dirty', 'failed'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->distinct()->pluck('admin_id');
    }

    /** @return array{0: int, 1: int} sent, failed */
    private function sendFor(int $adminId): array
    {
        $sent = 0;
        $failed = 0;
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $rows = DB::table('telecaller_lead_sync')->where('admin_id', $adminId)->whereIn('status', ['dirty', 'failed'])
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                ->orderBy('id')->limit(self::BATCH)->get();
            if ($rows->isEmpty()) {
                break;
            }
            [$s, $f] = $this->sendBatch($adminId, $rows);
            $sent += $s;
            $failed += $f;
            if ($f > 0 && $s === 0) {
                break;   // Telecaller is not answering: try again next minute, with a back-off
            }
        }

        return [$sent, $failed];
    }

    /** @return array{0: int, 1: int} */
    private function sendBatch(int $adminId, $rows): array
    {
        $ids = $rows->pluck('lead_id')->map(fn ($i) => (int) $i)->all();
        $ledger = $rows->keyBy(fn ($r) => (int) $r->lead_id);
        $leads = Lead::withoutGlobalScopes()->withTrashed()
            ->with(['contact.phones', 'contact.emails', 'contact.companies', 'stage', 'pipeline', 'source', 'assignee'])
            ->whereIn('id', $ids)->get()->keyBy('id');
        $custom = TelecallerSetting::where('admin_id', $adminId)->value('lead_status_map');
        $custom = is_string($custom) ? json_decode($custom, true) : $custom;

        $items = [];
        $hashes = [];
        foreach ($ids as $id) {
            $lead = $leads->get($id);
            $row = $ledger[$id];
            if (! $lead) {
                // Deleted for good. If Telecaller ever had it, tell it; otherwise there is nothing to say.
                if ($row->sent_at || $row->telecaller_lead_id) {
                    $items[$id] = ['id' => $id, 'updated_at' => now()->toIso8601String(), 'deleted' => true, 'name' => null, 'phones' => [], 'status' => null];
                    $hashes[$id] = null;
                } else {
                    $this->mark($id, 'skipped', 'The lead no longer exists.');
                }
                continue;
            }
            if ((int) $lead->admin_id !== $adminId) {
                $this->mark($id, 'skipped', 'The lead belongs to another company.');
                continue;
            }
            if ($lead->pipeline?->datasource_pipeline_id) {
                $this->mark($id, 'skipped', 'A Data Source lead: not sent.');
                continue;
            }
            $deleted = $lead->trashed();
            if ($deleted && ! $row->sent_at && ! $row->telecaller_lead_id) {
                $this->mark($id, 'skipped', 'Deleted before Telecaller ever got it.');
                continue;
            }
            $payload = $this->payload($lead, $deleted);
            if (! $deleted && ! $payload['phones']) {
                $this->mark($id, 'skipped', 'No phone number: Telecaller finds people by phone.');
                continue;
            }
            $hash = $this->hash($lead, $payload);
            if ($row->payload_hash === $hash) {
                $this->mark($id, 'sent', null);   // nothing Telecaller shows has changed
                continue;
            }
            $stageChanged = $row->stage_id === null || (int) $row->stage_id !== (int) $lead->stage_id;
            $payload['status'] = $deleted || ! $stageChanged ? null : LeadStatusMap::forStage($lead->stage?->name, $custom);
            $items[$id] = $payload;
            $hashes[$id] = $hash;
        }
        if (! $items) {
            return [0, 0];
        }

        $body = json_encode([
            'event_id' => (string) Str::uuid(),
            'sent_at' => now()->toIso8601String(),
            'company' => ['setucrm_admin_email' => User::whereKey($adminId)->value('email')],
            'leads' => array_values($items),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = app(Client::class)->post('/api/v1/crm/leads', $body, 60);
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
            $result = $r['result'] ?? '';
            if (in_array($result, ['created', 'updated', 'ignored', 'deleted'], true)) {
                DB::table('telecaller_lead_sync')->where('lead_id', $id)->update([
                    'status' => 'sent', 'payload_hash' => $hashes[$id], 'stage_id' => $leads->get($id)?->stage_id,
                    'telecaller_lead_id' => $r['lead_id'] ?? null, 'attempts' => 0, 'next_attempt_at' => null,
                    'response_status' => $response['status'], 'last_error' => null, 'sent_at' => now(), 'updated_at' => now(),
                ]);
                $sent++;
            } elseif ($result === 'skipped') {
                // Telecaller will not take this one as it is (e.g. its number belongs to another lead there): not retried until it changes.
                DB::table('telecaller_lead_sync')->where('lead_id', $id)->update([
                    'status' => 'skipped', 'payload_hash' => $hashes[$id], 'attempts' => 0, 'next_attempt_at' => null,
                    'response_status' => $response['status'], 'last_error' => mb_substr((string) ($r['error'] ?? 'Telecaller did not take this lead.'), 0, 500), 'updated_at' => now(),
                ]);
            } else {
                $this->fail($id, $r['error'] ?? 'Telecaller did not answer for this lead.', $response['status']);
                $failed++;
            }
        }

        return [$sent, $failed];
    }

    private function mark(int $leadId, string $status, ?string $note): void
    {
        DB::table('telecaller_lead_sync')->where('lead_id', $leadId)->update([
            'status' => $status, 'last_error' => $note, 'next_attempt_at' => null, 'updated_at' => now(),
        ]);
    }

    private function fail(int $leadId, string $error, ?int $status): void
    {
        $attempts = ((int) DB::table('telecaller_lead_sync')->where('lead_id', $leadId)->value('attempts')) + 1;
        // 1, 2, 4 … minutes, then every 6 hours at most.
        $wait = min(360, 2 ** min($attempts - 1, 9));
        DB::table('telecaller_lead_sync')->where('lead_id', $leadId)->update([
            'status' => 'failed', 'attempts' => $attempts, 'next_attempt_at' => now()->addMinutes($wait),
            'response_status' => $status, 'last_error' => mb_substr($error, 0, 500), 'updated_at' => now(),
        ]);
    }

    // --------------------------------------------------------------------------------------- payload

    /**
     * One lead as the Telecaller contract wants it (docs/telecaller-lead-sync.md). `status` is filled in by the sender
     * (only when the stage changed); `updated_at` is the time of sending, so a late retry never overwrites a newer push.
     */
    public function payload(Lead $lead, bool $deleted = false): array
    {
        $contact = $lead->contact;
        $phones = $contact ? $contact->phones->pluck('phone')->map(fn ($p) => trim((string) $p))
            ->filter(fn ($p) => strlen(preg_replace('/\D+/', '', $p)) >= 6)->unique()->values()->all() : [];
        $owner = $lead->assignee;

        return [
            'id' => (int) $lead->id,
            'updated_at' => now()->toIso8601String(),
            'deleted' => $deleted,
            'name' => mb_substr((string) ($contact?->name ?: $lead->title ?: 'Lead #'.$lead->id), 0, 255),
            'phones' => $phones,
            'email' => $contact?->emails->pluck('email')->filter()->first(),
            'company' => $contact ? mb_substr((string) ($contact->companies->sortBy('position')->first()?->name ?? ''), 0, 255) ?: null : null,
            'city' => $contact?->city ?: null,
            'source' => $lead->source?->name,
            'pipeline' => $lead->pipeline?->name,
            'stage' => $lead->stage?->name,
            'status' => null,
            'assignee' => $owner ? ['id' => (int) $owner->id, 'name' => $owner->name, 'phone' => $owner->phone] : null,
        ];
    }

    /** What Telecaller shows, as one fingerprint: the same lead with the same content is not sent twice. */
    private function hash(Lead $lead, array $payload): string
    {
        $parts = $payload;
        unset($parts['updated_at'], $parts['status']);
        $parts['stage_id'] = $lead->stage_id;
        $parts['pipeline_id'] = $lead->pipeline_id;

        return sha1(json_encode($parts, JSON_UNESCAPED_UNICODE));
    }
}
