<?php

namespace App\WaLite\Automation;

use App\WaLite\Automation\Models\Broadcast;
use App\WaLite\Automation\Models\BroadcastRecipient;
use App\WaLite\Automation\Models\Template;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\CrmBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sends a broadcast slowly, one message at a time, from one linked number.
 *
 * WhatsApp watches linked-device numbers for bulk sending, so this is
 * deliberately cautious: a few messages a minute with random gaps, a daily cap
 * per number, a pause when the number disconnects, and an opt-out tag ("STOP").
 */
class Broadcaster
{
    public static function optOutTag(): string
    {
        return (string) config('walite.broadcast.optout_tag', 'No WhatsApp broadcast');
    }

    /** Called every 15 seconds by walite:automation-tick. */
    public static function tick(): int
    {
        Broadcast::where('status', 'scheduled')->where('scheduled_at', '<=', now())
            ->update(['status' => 'sending', 'started_at' => now(), 'last_error' => null]);
        $sent = 0;
        foreach (Broadcast::where('status', 'sending')->orderBy('id')->get() as $b) {
            // Bulk gate: a broadcast is bulk. All its sends share one batch, so their webhooks take the bulk lane.
            // (A Salesbot reply to a live incoming message is not a broadcast and stays live.)
            $sent += (int) \App\BulkGate\Origin::run(\App\BulkGate\Origin::BULK_ACTION, 'walite-broadcast:'.$b->id, fn () => self::pump($b));
        }

        return $sent;
    }

    private static function pump(Broadcast $b): int
    {
        $account = WaLiteAccount::withTrashed()->find($b->account_id);
        if (! $account || $account->trashed() || ! $account->is_active || ! $account->isConnected()) {
            $b->update(['status' => 'paused', 'last_error' => 'Paused because "'.($account->name ?? 'the number').'" is not connected. Reconnect it, then press Resume.']);

            return 0;
        }
        $perMinute = max(1, min((int) $b->per_minute, Broadcast::MAX_PER_MINUTE));
        $dailyCap = max(1, min((int) $b->daily_cap, Broadcast::MAX_PER_DAY));
        $sentToday = BroadcastRecipient::join('walite_broadcasts', 'walite_broadcasts.id', '=', 'walite_broadcast_recipients.broadcast_id')
            ->where('walite_broadcasts.account_id', $account->id)->where('walite_broadcast_recipients.sent_at', '>=', now()->startOfDay())->count();
        if ($sentToday >= $dailyCap) {
            if ($b->last_error === null || ! str_starts_with($b->last_error, 'Daily limit')) {
                $b->update(['last_error' => 'Daily limit of '.$dailyCap.' messages for this number reached — sending continues tomorrow.']);
            }

            return 0;
        }

        $key = 'walite_bc_next_'.$account->id;      // spacing is per number, across all its broadcasts
        $gap = 60 / $perMinute;
        $sent = 0;
        while ($sent < 2 && microtime(true) >= (float) Cache::get($key, 0)) {
            $r = BroadcastRecipient::where('broadcast_id', $b->id)->where('status', 'pending')->orderBy('id')->first();
            if (! $r) {
                $b->update(['status' => 'done', 'finished_at' => now(), 'last_error' => null]);
                break;
            }
            $ok = self::sendOne($b, $account, $r);
            // random gap between gap and 1.6 × gap, so messages don't go out on a perfect beat
            Cache::put($key, microtime(true) + $gap * (1 + mt_rand(0, 60) / 100), 3600);
            if ($ok === 'disconnected') {
                $b->update(['status' => 'paused', 'last_error' => 'Paused: WhatsApp reported the number is not connected. Reconnect it, then press Resume.']);
                break;
            }
            $sent++;
        }
        if ($b->status === 'sending' && $b->last_error && str_starts_with($b->last_error, 'Daily limit')) {
            $b->update(['last_error' => null]);
        }

        return $sent;
    }

    /** @return string sent|failed|skipped|disconnected */
    private static function sendOne(Broadcast $b, WaLiteAccount $account, BroadcastRecipient $r): string
    {
        if ($r->lead_id && self::optedOut((int) $r->lead_id, (int) $b->admin_id)) {
            $r->update(['status' => 'skipped', 'error' => 'Opted out ("'.self::optOutTag().'" tag)']);

            return 'skipped';
        }
        $text = $b->body;
        $media = $b->media();
        if ($b->template_id && ($tpl = Template::where('admin_id', $b->admin_id)->find($b->template_id))) {
            $text = $text ?: $tpl->body;
            $media = $media ?: $tpl->media();
        }
        try {
            $msg = Outbox::send($account, $r->phone, Outbox::fill($text, $r->lead_id ? (int) $r->lead_id : null, $account, $r->name), $media,
                'broadcast:'.$b->id, $r->lead_id ? (int) $r->lead_id : null, (int) $b->created_by);
            $extraErr = null;
            foreach ($b->extraMedia() as $m) {                 // more files (photo + PDF...): one message each, right after
                try {
                    Outbox::send($account, $r->phone, null, $m, 'broadcast:'.$b->id, $r->lead_id ? (int) $r->lead_id : null, (int) $b->created_by);
                } catch (\Throwable $e) {
                    $extraErr = mb_substr('Message sent, but "'.($m['name'] ?? 'file').'" failed: '.$e->getMessage(), 0, 250);
                }
            }
            $r->update(['status' => 'sent', 'message_id' => $msg->id, 'sent_at' => now(), 'error' => $extraErr]);
            $b->increment('sent');

            return 'sent';
        } catch (\Throwable $e) {
            $err = mb_substr($e->getMessage(), 0, 250);
            if (stripos($err, 'not connected') !== false || stripos($err, 'switched off') !== false) {
                return 'disconnected';   // recipient stays pending; the broadcast pauses
            }
            $r->update(['status' => 'failed', 'error' => $err]);
            $b->increment('failed');

            return 'failed';
        }
    }

    /** A reply from someone a broadcast reached in the last 14 days counts as a reply to it. */
    public static function markReply(WaLiteAccount $account, WaLiteChat $chat): void
    {
        $phone = $chat->phone ?: explode('@', (string) $chat->jid)[0];
        $key = CrmBridge::phoneKey($phone);
        if (! $key) {
            return;
        }
        $rows = BroadcastRecipient::join('walite_broadcasts', 'walite_broadcasts.id', '=', 'walite_broadcast_recipients.broadcast_id')
            ->where('walite_broadcasts.account_id', $account->id)
            ->where('walite_broadcast_recipients.status', 'sent')->whereNull('walite_broadcast_recipients.replied_at')
            ->where('walite_broadcast_recipients.sent_at', '>=', now()->subDays(14))
            ->where('walite_broadcast_recipients.phone', 'like', '%'.$key)
            ->get(['walite_broadcast_recipients.id', 'walite_broadcast_recipients.broadcast_id']);
        foreach ($rows as $row) {
            BroadcastRecipient::whereKey($row->id)->update(['replied_at' => now()]);
            Broadcast::whereKey($row->broadcast_id)->increment('replied');
        }
    }

    public static function optedOut(int $leadId, int $adminId): bool
    {
        return DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('tags.admin_id', $adminId)->whereRaw('LOWER(tags.name) = ?', [mb_strtolower(self::optOutTag())])
            ->where('taggables.taggable_type', \App\Models\Lead::class)->where('taggables.taggable_id', $leadId)->exists();
    }

    /**
     * Build the recipient list from lead ids: one row per WhatsApp number
     * (duplicates and leads without a number are left out).
     *
     * @return array{added:int, no_phone:int, duplicates:int, opted_out:int}
     */
    public static function fill(Broadcast $b, array $leadIds): array
    {
        $stats = ['added' => 0, 'no_phone' => 0, 'duplicates' => 0, 'opted_out' => 0];
        $seen = [];
        $names = DB::table('leads')->leftJoin('contacts', 'contacts.id', '=', 'leads.contact_id')
            ->whereIn('leads.id', $leadIds)->pluck('contacts.name', 'leads.id');
        foreach (array_slice(array_values(array_unique(array_map('intval', $leadIds))), 0, (int) config('walite.broadcast.max_recipients', 1000)) as $leadId) {
            $phone = CrmBridge::primaryPhoneForLead($leadId);
            $key = $phone ? CrmBridge::phoneKey($phone) : null;
            if (! $key) {
                $stats['no_phone']++;
                continue;
            }
            if (isset($seen[$key])) {
                $stats['duplicates']++;
                continue;
            }
            $seen[$key] = true;
            if (self::optedOut($leadId, (int) $b->admin_id)) {
                $stats['opted_out']++;
                continue;
            }
            BroadcastRecipient::create(['broadcast_id' => $b->id, 'lead_id' => $leadId, 'phone' => CrmBridge::digits($phone),
                'name' => ($n = $names[$leadId] ?? null) && $n !== 'Unknown' ? $n : null]);
            $stats['added']++;
        }
        $b->update(['total' => $stats['added']]);

        return $stats;
    }
}
